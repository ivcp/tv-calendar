<?php

declare(strict_types=1);

namespace App\DataObjects;

use App\Enum\NotificationChannel;

final class ClaimedNotification
{
    public function __construct(
        public readonly int $id,
        public readonly NotificationChannel $channel,
        public readonly NotificationMessage $content,
        public readonly int $attempts
    ) {}
}
