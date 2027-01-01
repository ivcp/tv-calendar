<?php

declare(strict_types=1);

namespace App\Services;

use App\Config;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

class IcsCalendarRenderer
{
    private const CRLF = "\r\n";
    private const FOLD_OCTETS = 75;
    private const DEFAULT_RUNTIME_MINUTES = 60;
    private const FALLBACK_HOST = 'tv-calendar';
    private const FALLBACK_APP_NAME = 'TV Show Calendar';

    public function __construct(
        private readonly Config $config
    ) {}

    /**
     * Builds a deterministic RFC 5545 calendar body. The same data must always
     * produce the same bytes so conditional requests can be answered with 304.
     *
     * @param array<int, array<string, mixed>> $episodes
     */
    public function render(array $episodes, string $host, string $appUrl): string
    {
        $host = trim($host) !== '' ? trim($host) : self::FALLBACK_HOST;
        $appUrl = rtrim(trim($appUrl), '/');
        $refreshInterval = $this->refreshInterval();
        $appName = $this->appName();

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//' . $appName . '//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . $appName,
            'REFRESH-INTERVAL;VALUE=DURATION:' . $refreshInterval,
            'X-PUBLISHED-TTL:' . $refreshInterval,
        ];

        foreach ($episodes as $episode) {
            array_push($lines, ...$this->eventLines($episode, $host, $appUrl));
        }

        $lines[] = 'END:VCALENDAR';

        $folded = array_map(
            fn(string $line): string => $this->foldLine($line),
            $lines
        );

        return implode(self::CRLF, $folded) . self::CRLF;
    }

    /**
     * @param array<string, mixed> $episode
     * @return string[]
     */
    private function eventLines(array $episode, string $host, string $appUrl): array
    {
        $airstamp = $this->toUtc($episode['airstamp'] ?? null);
        $updatedAt = $this->toUtc($episode['updated_at'] ?? null);
        $runtimeMinutes = $this->runtimeMinutes($episode);
        $endTimestamp = $airstamp->getTimestamp() + ($runtimeMinutes * 60);

        $uid = sprintf('episode-%d@%s', (int) ($episode['tv_maze_episode_id'] ?? 0), $host);
        $stamp = $updatedAt->format('Ymd\THis\Z');

        $lines = [
            'BEGIN:VEVENT',
            'UID:' . $uid,
            'DTSTAMP:' . $stamp,
            'LAST-MODIFIED:' . $stamp,
            'DTSTART:' . $airstamp->format('Ymd\THis\Z'),
            'DTEND:' . gmdate('Ymd\THis\Z', $endTimestamp),
            'SUMMARY:' . $this->escapeText($this->summary($episode)),
        ];

        $description = $this->description($episode, $appUrl);
        if ($description !== '') {
            $lines[] = 'DESCRIPTION:' . $this->escapeText($description);
        }

        $url = $this->showUrl($episode, $appUrl);
        if ($url !== null) {
            $lines[] = 'URL:' . $url;
        }

        $lines[] = 'TRANSP:TRANSPARENT';
        $lines[] = 'END:VEVENT';

        return $lines;
    }

    /**
     * @param array<string, mixed> $episode
     */
    private function summary(array $episode): string
    {
        $title = trim((string) ($episode['show_name'] ?? ''));
        $season = $episode['season'] ?? null;
        $number = $episode['number'] ?? null;

        if ($season !== null && $number !== null) {
            $title = trim($title . sprintf(' S%d E%d', (int) $season, (int) $number));
        }

        $type = (string) ($episode['type'] ?? '');
        if ($type !== '' && str_contains($type, 'special')) {
            $title .= ' (special)';
        }

        $episodeName = trim((string) ($episode['name'] ?? ''));
        if ($episodeName !== '') {
            $title = ($title !== '' ? $title . ' - ' : '') . $episodeName;
        }

        return $title !== '' ? $title : 'Episode';
    }

    /**
     * @param array<string, mixed> $episode
     */
    private function description(array $episode, string $appUrl): string
    {
        $parts = [];

        $summary = trim((string) ($episode['summary'] ?? ''));
        if ($summary !== '') {
            $parts[] = $summary;
        }

        $channel = trim((string) ($episode['network_name'] ?? ''));
        if ($channel === '') {
            $channel = trim((string) ($episode['web_channel_name'] ?? ''));
        }
        if ($channel !== '') {
            $parts[] = 'Available on: ' . $channel;
        }

        $url = $this->showUrl($episode, $appUrl);
        if ($url !== null) {
            $parts[] = $url;
        }

        return implode("\n\n", $parts);
    }

    /**
     * @param array<string, mixed> $episode
     */
    private function showUrl(array $episode, string $appUrl): ?string
    {
        if ($appUrl === '') {
            return null;
        }

        $showId = (int) ($episode['show_id'] ?? 0);
        $slug = trim((string) ($episode['show_slug'] ?? ''));

        return $appUrl . '/shows/' . $showId . ($slug !== '' ? '-' . $slug : '');
    }

    /**
     * @param array<string, mixed> $episode
     */
    private function runtimeMinutes(array $episode): int
    {
        foreach ([$episode['runtime'] ?? null, $episode['show_runtime'] ?? null] as $value) {
            if ($value !== null && (int) $value > 0) {
                return (int) $value;
            }
        }

        return self::DEFAULT_RUNTIME_MINUTES;
    }

    private function toUtc(mixed $value): DateTimeImmutable
    {
        $utc = new DateTimeZone('UTC');

        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value)->setTimezone($utc);
        }

        $string = is_string($value) ? trim($value) : '';

        try {
            $date = $string !== '' ? new DateTimeImmutable($string, $utc) : new DateTimeImmutable('now', $utc);
        } catch (\Exception) {
            $date = new DateTimeImmutable('now', $utc);
        }

        return $date->setTimezone($utc);
    }

    private function appName(): string
    {
        $appName = trim((string) $this->config->get('app_name', ''));

        return $appName !== '' ? $this->escapeText($appName) : self::FALLBACK_APP_NAME;
    }

    private function refreshInterval(): string
    {
        $interval = (string) $this->config->get('ics.refresh_interval', 'PT6H');

        return preg_match('/^P[A-Z0-9]+$/', $interval) === 1 ? $interval : 'PT6H';
    }

    private function escapeText(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? $value;

        $value = str_replace('\\', '\\\\', $value);

        return str_replace(
            ["\n", ';', ','],
            ['\\n', '\\;', '\\,'],
            $value
        );
    }

    /**
     * Folds a content line at 75 octets (not characters) without splitting a
     * multibyte UTF-8 sequence. Continuation lines start with a single space.
     */
    private function foldLine(string $line): string
    {
        if (strlen($line) <= self::FOLD_OCTETS) {
            return $line;
        }

        $characters = preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY);
        if ($characters === false) {
            return $line;
        }

        $chunks = [];
        $current = '';
        $currentLength = 0;
        $limit = self::FOLD_OCTETS;

        foreach ($characters as $character) {
            $characterLength = strlen($character);

            if ($current !== '' && $currentLength + $characterLength > $limit) {
                $chunks[] = $current;
                $current = '';
                $currentLength = 0;
                $limit = self::FOLD_OCTETS - 1;
            }

            $current .= $character;
            $currentLength += $characterLength;
        }

        if ($current !== '') {
            $chunks[] = $current;
        }

        return implode(self::CRLF . ' ', $chunks);
    }
}
