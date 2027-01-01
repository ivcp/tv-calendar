<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Config;
use App\Services\IcsCalendarRenderer;
use PHPUnit\Framework\TestCase;

final class IcsCalendarRendererTest extends TestCase
{
    public function testRendersCalendarWithCrfLineEndingsAndMeta(): void
    {
        $body = $this->renderer()->render([$this->episode()], 'tv-calendar.test', 'https://tv-calendar.test');

        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\nVERSION:2.0\r\n", $body);
        $this->assertStringEndsWith("END:VCALENDAR\r\n", $body);
        $this->assertStringContainsString("PRODID:-//TV Show Calendar//EN\r\n", $body);
        $this->assertStringContainsString("CALSCALE:GREGORIAN\r\n", $body);
        $this->assertStringContainsString("METHOD:PUBLISH\r\n", $body);
        $this->assertStringContainsString("X-WR-CALNAME:TV Show Calendar\r\n", $body);
        $this->assertStringContainsString("REFRESH-INTERVAL;VALUE=DURATION:PT6H\r\n", $body);
        $this->assertStringContainsString("X-PUBLISHED-TTL:PT6H\r\n", $body);

        $withoutCrlf = str_replace("\r\n", '', $body);
        $this->assertStringNotContainsString("\n", $withoutCrlf);
        $this->assertStringNotContainsString("\r", $withoutCrlf);
    }

    public function testUsesConfiguredAppNameInCalendarMetadata(): void
    {
        $renderer = new IcsCalendarRenderer(new Config([
            'app_name' => 'My TV Guide',
            'ics' => [
                'refresh_interval' => 'PT6H',
            ],
        ]));

        $body = $renderer->render([], 'tv-calendar.test', '');

        $this->assertStringContainsString("PRODID:-//My TV Guide//EN\r\n", $body);
        $this->assertStringContainsString("X-WR-CALNAME:My TV Guide\r\n", $body);
    }

    public function testRendersEventDetailsInUtc(): void
    {
        $body = $this->renderer()->render([$this->episode()], 'tv-calendar.test', 'https://tv-calendar.test');

        $this->assertStringContainsString("BEGIN:VEVENT\r\n", $body);
        $this->assertStringContainsString("UID:episode-4242@tv-calendar.test\r\n", $body);
        $this->assertStringContainsString("DTSTAMP:20270101T100000Z\r\n", $body);
        $this->assertStringContainsString("LAST-MODIFIED:20270101T100000Z\r\n", $body);
        $this->assertStringContainsString("DTSTART:20270102T030000Z\r\n", $body);
        $this->assertStringContainsString("DTEND:20270102T034500Z\r\n", $body);
        $this->assertStringContainsString("SUMMARY:Severance S1 E2 - Pilot\r\n", $body);
        $this->assertStringContainsString("URL:https://tv-calendar.test/shows/7-severance\r\n", $body);
        $this->assertStringContainsString("TRANSP:TRANSPARENT\r\n", $body);
        $this->assertStringContainsString("END:VEVENT\r\n", $body);
    }

    public function testConvertsOffsetAirstampToUtc(): void
    {
        $body = $this->renderer()->render([
            $this->episode(['airstamp' => '2027-01-02T04:00:00+02:00']),
        ], 'tv-calendar.test', 'https://tv-calendar.test');

        $this->assertStringContainsString("DTSTART:20270102T020000Z\r\n", $body);
    }

    public function testRuntimeFallsBackToShowRuntimeThenDefault(): void
    {
        $withShowRuntime = $this->renderer()->render([
            $this->episode(['runtime' => null, 'show_runtime' => 50]),
        ], 'tv-calendar.test', '');
        $this->assertStringContainsString("DTEND:20270102T035000Z\r\n", $withShowRuntime);

        $withDefault = $this->renderer()->render([
            $this->episode(['runtime' => null, 'show_runtime' => null]),
        ], 'tv-calendar.test', '');
        $this->assertStringContainsString("DTEND:20270102T040000Z\r\n", $withDefault);
    }

    public function testFormatsSpecialsAndEpisodesWithoutNumbers(): void
    {
        $body = $this->renderer()->render([
            $this->episode(['type' => 'special']),
            $this->episode([
                'tv_maze_episode_id' => 4243,
                'season' => null,
                'number' => null,
                'name' => 'Holiday Special',
                'type' => 'regular',
            ]),
        ], 'tv-calendar.test', '');

        $this->assertStringContainsString("SUMMARY:Severance S1 E2 (special) - Pilot\r\n", $body);
        $this->assertStringContainsString("SUMMARY:Severance - Holiday Special\r\n", $body);
    }

    public function testDescriptionIncludesEscapedSummaryChannelAndLink(): void
    {
        $body = $this->renderer()->render([
            $this->episode(['summary' => "Line one\nLine two, with; commas \\ and backslash"]),
        ], 'tv-calendar.test', 'https://tv-calendar.test');

        $this->assertStringContainsString(
            'DESCRIPTION:Line one\\nLine two\\, with\\; commas \\\\ and backslash'
            . '\\n\\nAvailable on: Apple TV+\\n\\nhttps://tv-calendar.test/shows/7-severance',
            str_replace("\r\n ", '', $body)
        );
    }

    public function testFallsBackToWebChannelWhenNetworkIsMissing(): void
    {
        $body = $this->renderer()->render([
            $this->episode(['network_name' => null, 'web_channel_name' => 'Netflix']),
        ], 'tv-calendar.test', '');

        $this->assertStringContainsString('Available on: Netflix', $body);
    }

    public function testOmitsUrlWhenAppUrlIsEmpty(): void
    {
        $body = $this->renderer()->render([$this->episode()], 'tv-calendar.test', '');

        $this->assertStringNotContainsString("\r\nURL:", $body);
    }

    public function testFoldsLongLinesWithoutSplittingMultibyteCharacters(): void
    {
        $longSummary = str_repeat('č', 100);
        $body = $this->renderer()->render([
            $this->episode([
                'summary' => $longSummary,
                'network_name' => null,
                'web_channel_name' => null,
            ]),
        ], 'tv-calendar.test', '');

        $this->assertTrue(mb_check_encoding($body, 'UTF-8'));

        foreach (explode("\r\n", rtrim($body, "\r\n")) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line), 'Encoded line is longer than 75 octets');
        }

        $foldedDescription = array_values(array_filter(
            explode("\r\n", $body),
            fn(string $line): bool => str_starts_with($line, 'DESCRIPTION:')
                || str_starts_with($line, ' ')
        ));
        $unfolded = str_replace("\r\n ", '', implode("\r\n", $foldedDescription));
        $this->assertSame('DESCRIPTION:' . $longSummary, $unfolded);
    }

    public function testOutputIsDeterministicForTheSameData(): void
    {
        $episodes = [$this->episode()];

        $first = $this->renderer()->render($episodes, 'tv-calendar.test', 'https://tv-calendar.test');
        $second = $this->renderer()->render($episodes, 'tv-calendar.test', 'https://tv-calendar.test');

        $this->assertSame($first, $second);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function episode(array $overrides = []): array
    {
        return array_merge([
            'tv_maze_episode_id' => 4242,
            'name' => 'Pilot',
            'season' => 1,
            'number' => 2,
            'summary' => 'A regular summary',
            'type' => 'regular',
            'airstamp' => '2027-01-02T03:00:00+00:00',
            'runtime' => 45,
            'updated_at' => '2027-01-01 10:00:00',
            'show_id' => 7,
            'show_name' => 'Severance',
            'show_slug' => 'severance',
            'show_runtime' => 50,
            'network_name' => 'Apple TV+',
            'web_channel_name' => null,
        ], $overrides);
    }

    private function renderer(): IcsCalendarRenderer
    {
        return new IcsCalendarRenderer(new Config([
            'app_name' => 'TV Show Calendar',
            'ics' => [
                'refresh_interval' => 'PT6H',
            ],
        ]));
    }
}
