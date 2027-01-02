<?php

declare(strict_types=1);

namespace App\DataObjects;

final class NotificationRateLimitDecision
{
    public function __construct(
        public readonly bool $allowed,
        public readonly int $retryAfterSeconds = 0
    ) {}
}
