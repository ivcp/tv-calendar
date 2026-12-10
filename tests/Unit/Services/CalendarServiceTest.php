<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Config;
use App\Enum\ScheduleType;
use App\Services\CalendarService;
use App\Services\EpisodeService;
use App\Services\ShowPageService;
use App\Services\ShowService;
use PHPUnit\Framework\TestCase;

final class CalendarServiceTest extends TestCase
{
    public function testItExposesTheShowSummaryForSeriesPremieres(): void
    {
        $episodeService = $this->createMock(EpisodeService::class);
        $episodeService->expects($this->once())
            ->method('getEpisodesForMonth')
            ->willReturn([
                $this->episodeRow(
                    id: 1,
                    season: 1,
                    number: 1,
                    summary: '<p>Episode summary</p>',
                    showSummary: '<p>Show &amp; summary</p>',
                ),
                $this->episodeRow(
                    id: 2,
                    season: 1,
                    number: 2,
                    summary: '<p>Second episode</p>',
                    showSummary: null,
                ),
            ]);

        $showService = $this->createMock(ShowService::class);
        $showService->method('slugify')->willReturn('popular-show');

        $service = new CalendarService(
            $episodeService,
            $showService,
            new ShowPageService(new Config([])),
        );

        $episodes = $service->getSchedule(
            '2026-12-01',
            'UTC',
            ScheduleType::Popular,
            null,
            []
        )['episodes'];

        $this->assertSame('Show & summary', $episodes[0]->showSummary);
        $this->assertSame('Episode summary', $episodes[0]->episodeSummary);
        $this->assertNull($episodes[1]->showSummary);
        $this->assertSame('Second episode', $episodes[1]->episodeSummary);
    }

    /**
     * @return array<string, mixed>
     */
    private function episodeRow(
        int $id,
        int $season,
        int $number,
        string $summary,
        ?string $showSummary,
    ): array {
        return [
            'id' => $id,
            'showName' => 'Popular Show',
            'episodeName' => 'Episode ' . $id,
            'season' => $season,
            'number' => $number,
            'summary' => $summary,
            'type' => 'regular',
            'airstamp' => '2026-12-01 00:00:00+00',
            'runtime' => 42,
            'image' => 'img.jpg',
            'showId' => 1,
            'networkName' => 'HBO',
            'webChannelName' => 'Max',
            'showSummary' => $showSummary,
        ];
    }
}
