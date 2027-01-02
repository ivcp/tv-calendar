<?php

declare(strict_types=1);

namespace App\Services;

final class TelegramChatIdValidator
{
    private const PATTERN = '/^-?\d{5,20}$/';

    public static function normalize(?string $chatId): ?string
    {
        if (! is_string($chatId)) {
            return null;
        }

        $trimmed = trim($chatId);

        return self::isValid($trimmed) ? $trimmed : null;
    }

    public static function isValid(?string $chatId): bool
    {
        return is_string($chatId) && preg_match(self::PATTERN, trim($chatId)) === 1;
    }
}
