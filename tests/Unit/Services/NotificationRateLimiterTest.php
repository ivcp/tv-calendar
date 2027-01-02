<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\NotificationRateLimiter;
use PHPUnit\Framework\TestCase;

final class NotificationRateLimiterTest extends TestCase
{
    public function testConsumesTokensUpToCapacityAndRefillsOverTime(): void
    {
        $now = 1000.0;
        $limiter = new NotificationRateLimiter();
        $limiter->setClock(static function () use (&$now): float {
            return $now;
        });

        $this->assertTrue($limiter->tryConsume('key', 2, 0.5)->allowed);
        $this->assertTrue($limiter->tryConsume('key', 2, 0.5)->allowed);

        $denied = $limiter->tryConsume('key', 2, 0.5);
        $this->assertFalse($denied->allowed);
        $this->assertSame(2, $denied->retryAfterSeconds);

        $now += 1.0;
        $stillDenied = $limiter->tryConsume('key', 2, 0.5);
        $this->assertFalse($stillDenied->allowed);
        $this->assertSame(1, $stillDenied->retryAfterSeconds);

        $now += 1.0;
        $this->assertTrue($limiter->tryConsume('key', 2, 0.5)->allowed);
    }

    public function testRefillDoesNotExceedCapacity(): void
    {
        $now = 1000.0;
        $limiter = new NotificationRateLimiter();
        $limiter->setClock(static function () use (&$now): float {
            return $now;
        });

        $this->assertTrue($limiter->tryConsume('key', 2, 1.0)->allowed);
        $this->assertTrue($limiter->tryConsume('key', 2, 1.0)->allowed);

        $now += 100.0;

        $this->assertTrue($limiter->tryConsume('key', 2, 1.0)->allowed);
        $this->assertTrue($limiter->tryConsume('key', 2, 1.0)->allowed);
        $this->assertFalse($limiter->tryConsume('key', 2, 1.0)->allowed);
    }

    public function testBlockPreventsUseUntilItExpires(): void
    {
        $now = 1000.0;
        $limiter = new NotificationRateLimiter();
        $limiter->setClock(static function () use (&$now): float {
            return $now;
        });

        $this->assertTrue($limiter->tryConsume('key', 1, 1.0)->allowed);
        $limiter->block('key', 10);

        $blocked = $limiter->tryConsume('key', 1, 1.0);
        $this->assertFalse($blocked->allowed);
        $this->assertSame(10, $blocked->retryAfterSeconds);

        $now += 5.0;
        $stillBlocked = $limiter->tryConsume('key', 1, 1.0);
        $this->assertFalse($stillBlocked->allowed);
        $this->assertSame(5, $stillBlocked->retryAfterSeconds);

        $now += 5.0;
        $this->assertTrue($limiter->tryConsume('key', 1, 1.0)->allowed);
    }

    public function testBucketsAreIndependent(): void
    {
        $limiter = new NotificationRateLimiter();

        $this->assertTrue($limiter->tryConsume('a', 1, 1.0)->allowed);
        $this->assertFalse($limiter->tryConsume('a', 1, 1.0)->allowed);
        $this->assertTrue($limiter->tryConsume('b', 1, 1.0)->allowed);
    }
}
