<?php

declare(strict_types=1);

namespace App\Services;

use App\Config;
use App\DataObjects\ClaimedNotification;
use App\Exception\NotificationFailedException;
use App\Exception\RetryableNotificationException;
use App\Notifications\NotificationSenderRegistry;
use DateTime;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManager;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\EachPromise;
use Throwable;

class NotificationSendingService
{
    private const LOCK_ID = 20270102120000;
    private const MAX_PROVIDER_RETRY_AFTER_SECONDS = 3600;

    private int $claimed = 0;
    private int $sent = 0;
    private int $retried = 0;
    private int $dead = 0;
    private int $errors = 0;

    public function __construct(
        private readonly EntityManager $entityManager,
        private readonly NotificationQueue $notificationQueue,
        private readonly NotificationSenderRegistry $senderRegistry,
        private readonly WebhookService $webhookService,
        private readonly Config $config
    ) {}

    public function run(): void
    {
        if (! $this->acquireLock()) {
            echo "Another notification sender run is already active. Skipping." . PHP_EOL;
            return;
        }

        try {
            $startedAt = microtime(true);
            $maxAttempts = max(1, (int) $this->config->get('notifications.worker.max_attempts', 5));
            $claimTimeout = max(1, (int) $this->config->get('notifications.worker.claim_timeout_seconds', 300));
            $batchSize = max(1, (int) $this->config->get('notifications.worker.batch_size', 50));
            $concurrency = max(1, (int) $this->config->get('notifications.worker.concurrency', 5));
            $runBudget = max(1, (int) $this->config->get('notifications.worker.run_budget_seconds', 50));
            $baseBackoff = max(1, (int) $this->config->get('notifications.worker.base_backoff_seconds', 30));
            $maxBackoff = max($baseBackoff, (int) $this->config->get('notifications.worker.max_backoff_seconds', 300));

            $recovered = $this->notificationQueue->recoverStaleClaims($maxAttempts, $claimTimeout);
            $pruned = $this->notificationQueue->prune(
                new DateTime(sprintf('-%d days', max(1, (int) $this->config->get('notifications.retention.sent_days', 1)))),
                new DateTime(sprintf('-%d days', max(1, (int) $this->config->get('notifications.retention.dead_days', 7))))
            );

            $deadline = $startedAt + $runBudget;

            do {
                $batch = $this->notificationQueue->claimDueBatch($batchSize);

                if ($batch === []) {
                    break;
                }

                $this->processBatch($batch, $concurrency, $maxAttempts, $baseBackoff, $maxBackoff);
            } while (microtime(true) < $deadline);

            $pending = $this->notificationQueue->countPending();

            echo <<<RESULT
        --------------------------
        NOTIFICATION SENDING SERVICE
        --
        CLAIMED: $this->claimed
        SENT: $this->sent
        RETRIED: $this->retried
        DEAD: $this->dead
        RECOVERED: $recovered
        PRUNED: $pruned
        PENDING: $pending
        ERRORS: $this->errors
        --------------------------\n
        RESULT;

            if ($this->errors > 0 || $recovered > 0) {
                $this->webhookService->send(
                    $this->config->get('webhook_url'),
                    sprintf(
                        '🚨 Notification Sending Service: %d error(s), %d retried, %d dead, %d stale claim(s) recovered. Check the logs.',
                        $this->errors,
                        $this->retried,
                        $this->dead,
                        $recovered
                    )
                );
            }
        } finally {
            $this->releaseLock();
        }
    }

    /**
     * @param ClaimedNotification[] $batch
     */
    private function processBatch(
        array $batch,
        int $concurrency,
        int $maxAttempts,
        int $baseBackoff,
        int $maxBackoff
    ): void {
        $notificationsById = [];

        foreach ($batch as $notification) {
            $notificationsById[$notification->id] = $notification;
        }

        $this->claimed += count($batch);

        $promises = (function () use ($batch) {
            foreach ($batch as $notification) {
                try {
                    $promise = $this->senderRegistry
                        ->get($notification->channel)
                        ->sendAsync($notification->content);
                } catch (Throwable $e) {
                    $promise = Create::rejectionFor($e);
                }

                yield $notification->id => $promise;
            }
        })();

        $each = new EachPromise($promises, [
            'concurrency' => $concurrency,
            'fulfilled' => function (mixed $value, int|string $id) use ($notificationsById): void {
                $notification = $notificationsById[(int) $id];
                $this->notificationQueue->markSent($notification->id);
                $this->sent += 1;
            },
            'rejected' => function (
                mixed $reason,
                int|string $id
            ) use ($notificationsById, $maxAttempts, $baseBackoff, $maxBackoff): void {
                $notification = $notificationsById[(int) $id];
                $this->handleFailure($notification, $reason, $maxAttempts, $baseBackoff, $maxBackoff);
            },
        ]);

        $each->promise()->wait();
    }

    private function handleFailure(
        ClaimedNotification $notification,
        mixed $reason,
        int $maxAttempts,
        int $baseBackoff,
        int $maxBackoff
    ): void {
        if (! $reason instanceof Throwable) {
            $reason = new NotificationFailedException(
                'Unsupported notification failure: ' .
                (is_string($reason) ? $reason : get_debug_type($reason))
            );
        }

        if ($reason instanceof RetryableNotificationException) {
            $this->errors += 1;
            $this->logFailure('Retryable', $notification, $reason->getMessage());

            if ($notification->attempts >= $maxAttempts) {
                $this->notificationQueue->markDead($notification->id, $reason->getMessage());
                $this->dead += 1;
                return;
            }

            $delay = $this->retryDelay(
                $reason->retryAfterSeconds,
                $notification->attempts,
                $baseBackoff,
                $maxBackoff
            );
            $nextAttemptAt = new DateTime(sprintf('+%d seconds', $delay));

            $this->notificationQueue->scheduleRetry(
                $notification->id,
                $nextAttemptAt,
                $reason->getMessage()
            );
            $this->retried += 1;
            return;
        }

        if ($reason instanceof NotificationFailedException) {
            $this->errors += 1;
            $this->dead += 1;
            $this->logFailure('Permanent', $notification, $reason->getMessage());
            $this->notificationQueue->markDead($notification->id, $reason->getMessage());
            return;
        }

        $this->errors += 1;
        $this->dead += 1;
        $this->logFailure('Unexpected', $notification, $reason->getMessage());
        $this->notificationQueue->markDead($notification->id, $reason->getMessage());
    }

    private function retryDelay(
        ?int $retryAfterSeconds,
        int $attempts,
        int $baseBackoff,
        int $maxBackoff
    ): int {
        if ($retryAfterSeconds !== null) {
            return max(1, min($retryAfterSeconds, self::MAX_PROVIDER_RETRY_AFTER_SECONDS));
        }

        return min($baseBackoff * (2 ** max(0, $attempts - 1)), $maxBackoff);
    }

    private function logFailure(string $type, ClaimedNotification $notification, string $message): void
    {
        error_log(
            sprintf(
                '%s notification error for notification %d (%s): %s',
                $type,
                $notification->id,
                $notification->channel->value,
                $message
            )
        );
    }

    private function acquireLock(): bool
    {
        $result = $this->entityManager->getConnection()->fetchOne(
            'SELECT CASE WHEN pg_try_advisory_lock(:key) THEN 1 ELSE 0 END',
            ['key' => self::LOCK_ID],
            ['key' => ParameterType::INTEGER]
        );

        return (int) $result === 1;
    }

    private function releaseLock(): void
    {
        $this->entityManager->getConnection()->fetchOne(
            'SELECT pg_advisory_unlock(:key)',
            ['key' => self::LOCK_ID],
            ['key' => ParameterType::INTEGER]
        );
    }
}
