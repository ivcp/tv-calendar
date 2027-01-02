<?php

declare(strict_types=1);

namespace App\Notifications;

use App\DataObjects\NotificationMessage;
use GuzzleHttp\Promise\PromiseInterface;

interface NotificationSenderInterface
{
    /**
     * @throws \App\Exception\NotificationFailedException
     */
    public function send(NotificationMessage $content): void;

    /**
     * @return PromiseInterface<void>
     * @throws \App\Exception\NotificationFailedException
     */
    public function sendAsync(NotificationMessage $content): PromiseInterface;

    /**
     * @throws \App\Exception\NotificationFailedException
     */
    public function rateLimitKey(NotificationMessage $content): string;
}
