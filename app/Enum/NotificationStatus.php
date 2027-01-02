<?php

declare(strict_types=1);

namespace App\Enum;

enum NotificationStatus: string
{
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case SENT = 'sent';
    case DEAD = 'dead';
}
