<?php

declare(strict_types=1);

namespace App\Notifications;

use App\DataObjects\NotificationMessage;
use App\Entity\Notification;
use App\Enum\NotificationChannel;
use App\Enum\NotificationStatus;
use DateTime;
use Doctrine\ORM\EntityManager;
use SplObserver;
use SplSubject;

class DiscordNotificationScheduler implements SplObserver
{

    public function __construct(
        private readonly EntityManager $entityManager,
        private readonly NotificationMessage $content,
        private readonly int $scheduledTime
    ) {}

    public function update(
        SplSubject $subject
    ): void {
        $date = new DateTime();
        $date->setTimestamp($this->scheduledTime);

        $notification = new Notification();
        $notification->setContent((array) $this->content);
        $notification->setChannel(NotificationChannel::DISCORD);
        $notification->setScheduledTime($date);
        $notification->setStatus(NotificationStatus::PENDING);
        $notification->setNextAttemptAt(clone $date);

        $this->entityManager->persist($notification);
        $this->entityManager->flush();

        /** @var NotificationScheduler $subject */
        $subject->incrementMessagesCount();
    }
}
