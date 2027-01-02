<?php

declare(strict_types=1);

namespace App\Services;

use App\DataObjects\QueuedNotification;
use App\Entity\Notification;
use App\Enum\NotificationStatus;
use DateTime;
use Doctrine\ORM\EntityManager;

class NotificationQueue
{
    public function __construct(
        private readonly EntityManager $entityManager
    ) {}

    /**
     * @param QueuedNotification[] $notifications
     */
    public function enqueueBatch(array $notifications): int
    {
        if ($notifications === []) {
            return 0;
        }

        foreach ($notifications as $queuedNotification) {
            $date = new DateTime();
            $date->setTimestamp($queuedNotification->scheduledTimestamp);

            $notification = new Notification();
            $notification->setChannel($queuedNotification->channel);
            $notification->setContent((array) $queuedNotification->content);
            $notification->setScheduledTime($date);
            $notification->setStatus(NotificationStatus::PENDING);
            $notification->setNextAttemptAt(clone $date);

            $this->entityManager->persist($notification);
        }

        $this->entityManager->flush();

        return count($notifications);
    }
}
