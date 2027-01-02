<?php

declare(strict_types=1);

namespace Tests\Unit\Notifications;

use App\Enum\NotificationChannel;
use App\Exception\NotificationFailedException;
use App\Notifications\NotificationSenderInterface;
use App\Notifications\NotificationSenderRegistry;
use PHPUnit\Framework\TestCase;

final class NotificationSenderRegistryTest extends TestCase
{
    public function testReturnsRegisteredSenderForChannel(): void
    {
        $sender = $this->createStub(NotificationSenderInterface::class);
        $registry = new NotificationSenderRegistry([
            NotificationChannel::DISCORD->value => $sender,
        ]);

        $this->assertSame($sender, $registry->get(NotificationChannel::DISCORD));
    }

    public function testThrowsWhenChannelIsNotRegistered(): void
    {
        $registry = new NotificationSenderRegistry([]);

        $this->expectException(NotificationFailedException::class);
        $this->expectExceptionMessage('Unsupported notification channel: discord');
        $registry->get(NotificationChannel::DISCORD);
    }
}
