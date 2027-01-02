<?php

declare(strict_types=1);

namespace Tests\Unit\RequestValidators;

use App\Exception\ValidationException;
use App\RequestValidators\EnableTelegramNotificationsRequestValidator;
use PHPUnit\Framework\TestCase;

final class EnableTelegramNotificationsRequestValidatorTest extends TestCase
{
    public function testAcceptsNumericChatId(): void
    {
        $validator = new EnableTelegramNotificationsRequestValidator();

        $data = $validator->validate(['telegramChatId' => '123456789']);

        $this->assertSame('123456789', $data['telegramChatId']);
    }

    public function testTrimsAndAcceptsNegativeGroupChatId(): void
    {
        $validator = new EnableTelegramNotificationsRequestValidator();

        $data = $validator->validate(['telegramChatId' => ' -1001234567890 ']);

        $this->assertSame('-1001234567890', $data['telegramChatId']);
    }

    public function testRejectsNonNumericChatId(): void
    {
        $validator = new EnableTelegramNotificationsRequestValidator();

        $this->expectException(ValidationException::class);

        $validator->validate(['telegramChatId' => 'https://t.me/test']);
    }

    public function testRejectsMissingChatId(): void
    {
        $validator = new EnableTelegramNotificationsRequestValidator();

        $this->expectException(ValidationException::class);

        $validator->validate([]);
    }
}
