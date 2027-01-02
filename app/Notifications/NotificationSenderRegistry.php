<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enum\NotificationChannel;
use App\Exception\NotificationFailedException;

class NotificationSenderRegistry
{
    /**
     * @param array<string, NotificationSenderInterface> $senders
     */
    public function __construct(
        private readonly array $senders
    ) {}

    public function get(NotificationChannel $channel): NotificationSenderInterface
    {
        if (! isset($this->senders[$channel->value])) {
            throw new NotificationFailedException(
                'Unsupported notification channel: ' . $channel->value
            );
        }

        return $this->senders[$channel->value];
    }
}
