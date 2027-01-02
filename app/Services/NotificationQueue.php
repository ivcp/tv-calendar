<?php

declare(strict_types=1);

namespace App\Services;

use App\DataObjects\ClaimedNotification;
use App\DataObjects\NotificationMessage;
use App\DataObjects\QueuedNotification;
use App\Entity\Notification;
use App\Enum\NotificationChannel;
use App\Enum\NotificationStatus;
use DateTime;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManager;

class NotificationQueue
{
    private const TIMESTAMP_FORMAT = 'Y-m-d H:i:s';
    private const MAX_ERROR_LENGTH = 1000;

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

    public function recoverStaleClaims(int $maxAttempts, int $staleAfterSeconds): int
    {
        $staleBefore = new DateTime(sprintf('-%d seconds', max(1, $staleAfterSeconds)));

        return (int) $this->entityManager->getConnection()->executeStatement(
            "UPDATE notifications
             SET status = CASE WHEN attempts >= :maxAttempts THEN :dead ELSE :pending END,
                 claimed_at = NULL,
                 next_attempt_at = now(),
                 last_error = 'Worker claim timed out',
                 updated_at = now()
             WHERE status = :processing
               AND claimed_at IS NOT NULL
               AND claimed_at < :staleBefore",
            [
                'maxAttempts' => $maxAttempts,
                'dead' => NotificationStatus::DEAD->value,
                'pending' => NotificationStatus::PENDING->value,
                'processing' => NotificationStatus::PROCESSING->value,
                'staleBefore' => $staleBefore->format(self::TIMESTAMP_FORMAT),
            ],
            [
                'maxAttempts' => ParameterType::INTEGER,
            ]
        );
    }

    /**
     * @return ClaimedNotification[]
     */
    public function claimDueBatch(int $limit): array
    {
        if ($limit < 1) {
            return [];
        }

        $rows = $this->entityManager->getConnection()->fetchAllAssociative(
            "WITH due AS (
                SELECT id
                FROM notifications
                WHERE status = :pendingStatus
                  AND COALESCE(next_attempt_at, scheduled_time) <= now()
                  AND scheduled_time <= now()
                ORDER BY COALESCE(next_attempt_at, scheduled_time), id
                FOR UPDATE SKIP LOCKED
                LIMIT :limit
            )
            UPDATE notifications n
            SET status = :processingStatus,
                attempts = n.attempts + 1,
                claimed_at = now(),
                updated_at = now()
            FROM due
            WHERE n.id = due.id
            RETURNING n.id, n.channel, n.content, n.attempts",
            [
                'pendingStatus' => NotificationStatus::PENDING->value,
                'processingStatus' => NotificationStatus::PROCESSING->value,
                'limit' => $limit,
            ],
            [
                'limit' => ParameterType::INTEGER,
            ]
        );

        return array_map(fn (array $row): ClaimedNotification => $this->hydrateClaimed($row), $rows);
    }

    public function markSent(int $id): void
    {
        $this->entityManager->getConnection()->executeStatement(
            "UPDATE notifications
             SET status = :status,
                 claimed_at = NULL,
                 last_error = NULL,
                 updated_at = now()
             WHERE id = :id",
            [
                'status' => NotificationStatus::SENT->value,
                'id' => $id,
            ],
            [
                'id' => ParameterType::INTEGER,
            ]
        );
    }

    public function scheduleRetry(int $id, DateTime $nextAttemptAt, string $lastError): void
    {
        $this->entityManager->getConnection()->executeStatement(
            "UPDATE notifications
             SET status = :status,
                 claimed_at = NULL,
                 next_attempt_at = :nextAttemptAt,
                 last_error = :lastError,
                 updated_at = now()
             WHERE id = :id",
            [
                'status' => NotificationStatus::PENDING->value,
                'nextAttemptAt' => $nextAttemptAt->format(self::TIMESTAMP_FORMAT),
                'lastError' => $this->truncateError($lastError),
                'id' => $id,
            ],
            [
                'id' => ParameterType::INTEGER,
            ]
        );
    }

    public function deferRateLimited(int $id, DateTime $nextAttemptAt): void
    {
        $this->entityManager->getConnection()->executeStatement(
            "UPDATE notifications
             SET status = :status,
                 claimed_at = NULL,
                 attempts = GREATEST(attempts - 1, 0),
                 next_attempt_at = :nextAttemptAt,
                 updated_at = now()
             WHERE id = :id",
            [
                'status' => NotificationStatus::PENDING->value,
                'nextAttemptAt' => $nextAttemptAt->format(self::TIMESTAMP_FORMAT),
                'id' => $id,
            ],
            [
                'id' => ParameterType::INTEGER,
            ]
        );
    }

    public function markDead(int $id, string $lastError): void
    {
        $this->entityManager->getConnection()->executeStatement(
            "UPDATE notifications
             SET status = :status,
                 claimed_at = NULL,
                 last_error = :lastError,
                 updated_at = now()
             WHERE id = :id",
            [
                'status' => NotificationStatus::DEAD->value,
                'lastError' => $this->truncateError($lastError),
                'id' => $id,
            ],
            [
                'id' => ParameterType::INTEGER,
            ]
        );
    }

    public function prune(DateTime $sentBefore, DateTime $deadBefore): int
    {
        return (int) $this->entityManager->getConnection()->executeStatement(
            "DELETE FROM notifications
             WHERE (status = :sent AND updated_at < :sentBefore)
                OR (status = :dead AND updated_at < :deadBefore)",
            [
                'sent' => NotificationStatus::SENT->value,
                'dead' => NotificationStatus::DEAD->value,
                'sentBefore' => $sentBefore->format(self::TIMESTAMP_FORMAT),
                'deadBefore' => $deadBefore->format(self::TIMESTAMP_FORMAT),
            ]
        );
    }

    public function countPending(): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM notifications WHERE status = :status',
            ['status' => NotificationStatus::PENDING->value]
        );
    }

    private function hydrateClaimed(array $row): ClaimedNotification
    {
        $content = json_decode((string) $row['content'], true, 512, JSON_THROW_ON_ERROR);

        return new ClaimedNotification(
            id: (int) $row['id'],
            channel: NotificationChannel::from((string) $row['channel']),
            content: new NotificationMessage(
                (string) $content['address'],
                (string) $content['title'],
                (string) $content['message'],
                (string) $content['showLink']
            ),
            attempts: (int) $row['attempts']
        );
    }

    private function truncateError(string $error): string
    {
        return mb_substr($error, 0, self::MAX_ERROR_LENGTH, 'UTF-8');
    }
}
