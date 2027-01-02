<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\DataObjects\NotificationMessage;
use App\DataObjects\QueuedNotification;
use App\Entity\Notification;
use App\Enum\NotificationChannel;
use App\Enum\NotificationStatus;
use App\Services\NotificationQueue;
use DateTime;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\TestCase;

final class NotificationQueueTest extends TestCase
{
    public function testEnqueuesAllNotificationsAndFlushesOnce(): void
    {
        $em = $this->createMock(EntityManager::class);
        $persisted = [];

        $em->expects($this->exactly(2))
            ->method('persist')
            ->willReturnCallback(static function (object $entity) use (&$persisted): void {
                $persisted[] = $entity;
            });
        $em->expects($this->once())->method('flush');

        $queue = new NotificationQueue($em);
        $scheduledTimestamp = (new DateTime('+2 hours'))->getTimestamp();

        $count = $queue->enqueueBatch([
            new QueuedNotification(
                NotificationChannel::DISCORD,
                new NotificationMessage('address-1', 'title-1', 'message-1', 'link-1'),
                $scheduledTimestamp
            ),
            new QueuedNotification(
                NotificationChannel::DISCORD,
                new NotificationMessage('address-2', 'title-2', 'message-2', 'link-2'),
                $scheduledTimestamp
            ),
        ]);

        $this->assertSame(2, $count);
        $this->assertCount(2, $persisted);

        /** @var Notification $first */
        $first = $persisted[0];
        $this->assertSame(NotificationChannel::DISCORD, $first->getChannel());
        $this->assertSame(NotificationStatus::PENDING, $first->getStatus());
        $this->assertSame(0, $first->getAttempts());
        $this->assertSame($scheduledTimestamp, $first->getScheduledTime()->getTimestamp());
        $this->assertSame($scheduledTimestamp, $first->getNextAttemptAt()?->getTimestamp());
        $this->assertSame(
            [
                'address' => 'address-1',
                'title' => 'title-1',
                'message' => 'message-1',
                'showLink' => 'link-1',
            ],
            $first->getContent()
        );
    }

    public function testEmptyBatchDoesNotFlush(): void
    {
        $em = $this->createMock(EntityManager::class);
        $em->expects($this->never())->method('persist');
        $em->expects($this->never())->method('flush');

        $queue = new NotificationQueue($em);

        $this->assertSame(0, $queue->enqueueBatch([]));
    }
}
