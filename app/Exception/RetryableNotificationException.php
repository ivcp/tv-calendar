<?php

declare(strict_types=1);

namespace App\Exception;

class RetryableNotificationException extends NotificationFailedException
{
    public function __construct(
        string $message,
        public readonly ?int $retryAfterSeconds = null,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }
}
