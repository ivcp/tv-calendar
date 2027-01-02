<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\TelegramChatIdValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TelegramChatIdValidatorTest extends TestCase
{
    #[DataProvider('validChatIds')]
    public function testAcceptsValidChatIds(?string $chatId, ?string $normalized): void
    {
        $this->assertTrue(TelegramChatIdValidator::isValid($chatId));
        $this->assertSame($normalized, TelegramChatIdValidator::normalize($chatId));
    }

    public static function validChatIds(): array
    {
        return [
            'private chat' => ['123456789', '123456789'],
            'negative group' => ['-1001234567890', '-1001234567890'],
            'trimmed' => ['  -123456789  ', '-123456789'],
        ];
    }

    #[DataProvider('invalidChatIds')]
    public function testRejectsInvalidChatIds(?string $chatId): void
    {
        $this->assertFalse(TelegramChatIdValidator::isValid($chatId));
        $this->assertNull(TelegramChatIdValidator::normalize($chatId));
    }

    public static function invalidChatIds(): array
    {
        return [
            'null' => [null],
            'empty' => [''],
            'letters' => ['abc123456'],
            'too short' => ['1234'],
            'too long' => ['123456789012345678901'],
            'decimal' => ['12345.6'],
            'url' => ['https://t.me/test'],
            'spaces inside' => ['12345 6789'],
            'newline injection' => ["123456\n789"],
            'plus sign' => ['+123456789'],
            'double minus' => ['--123456789'],
        ];
    }
}
