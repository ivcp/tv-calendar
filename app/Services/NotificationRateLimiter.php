<?php

declare(strict_types=1);

namespace App\Services;

use App\DataObjects\NotificationRateLimitDecision;
use Closure;

class NotificationRateLimiter
{
    /** @var array<string, array{tokens: float, updatedAt: float, blockedUntil: float}> */
    private array $buckets = [];

    /** @var (Closure(): float)|null */
    private ?Closure $clock = null;

    public function setClock(?Closure $clock): void
    {
        $this->clock = $clock;
        $this->reset();
    }

    public function tryConsume(string $key, int $capacity, float $refillPerSecond): NotificationRateLimitDecision
    {
        $capacity = max(1, $capacity);
        $refillPerSecond = max(0.0001, $refillPerSecond);
        $now = $this->now();
        $bucket = $this->buckets[$key] ?? [
            'tokens' => (float) $capacity,
            'updatedAt' => $now,
            'blockedUntil' => 0.0,
        ];

        $elapsed = max(0.0, $now - $bucket['updatedAt']);
        $bucket['tokens'] = min((float) $capacity, $bucket['tokens'] + ($elapsed * $refillPerSecond));
        $bucket['updatedAt'] = $now;

        if ($bucket['blockedUntil'] > $now) {
            $this->buckets[$key] = $bucket;

            return new NotificationRateLimitDecision(
                false,
                max(1, (int) ceil($bucket['blockedUntil'] - $now))
            );
        }

        if ($bucket['tokens'] >= 1.0) {
            $bucket['tokens'] -= 1.0;
            $this->buckets[$key] = $bucket;

            return new NotificationRateLimitDecision(true);
        }

        $waitForToken = (1.0 - $bucket['tokens']) / $refillPerSecond;
        $this->buckets[$key] = $bucket;

        return new NotificationRateLimitDecision(
            false,
            max(1, (int) ceil($waitForToken))
        );
    }

    public function block(string $key, int $seconds): void
    {
        $seconds = max(1, $seconds);
        $now = $this->now();
        $bucket = $this->buckets[$key] ?? [
            'tokens' => 0.0,
            'updatedAt' => $now,
            'blockedUntil' => 0.0,
        ];

        $bucket['tokens'] = 0.0;
        $bucket['updatedAt'] = $now;
        $bucket['blockedUntil'] = max($bucket['blockedUntil'], $now + $seconds);
        $this->buckets[$key] = $bucket;
    }

    public function reset(): void
    {
        $this->buckets = [];
    }

    private function now(): float
    {
        return $this->clock !== null ? (float) ($this->clock)() : microtime(true);
    }
}
