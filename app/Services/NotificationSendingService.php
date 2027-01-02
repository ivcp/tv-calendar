<?php

declare(strict_types=1);

namespace App\Services;

use App\Config;
use App\DataObjects\ClaimedNotification;
use App\Enum\NotificationChannel;
use App\Exception\NotificationFailedException;
use App\Exception\RetryableNotificationException;
use App\Notifications\DiscordNotificationSender;
use DateTime;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManager;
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
        private readonly DiscordNotificationSender $discordNotificationSender,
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

                foreach ($batch as $notification) {
                    $this->process($notification, $maxAttempts, $baseBackoff, $maxBackoff);
                }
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

    private function process(
        ClaimedNotification $notification,
        int $maxAttempts,
        int $baseBackoff,
        int $maxBackoff
    ): void {
        $this->claimed += 1;

        try {
            $this->send($notification);
        } catch (RetryableNotificationException $e) {
            $this->errors += 1;
            $this->logFailure('Retryable', $notification, $e->getMessage());

            if ($notification->attempts >= $maxAttempts) {
                $this->notificationQueue->markDead($notification->id, $e->getMessage());
                $this->dead += 1;
                return;
            }

            $delay = $this->retryDelay($e->retryAfterSeconds, $notification->attempts, $baseBackoff, $maxBackoff);
            $nextAttemptAt = new DateTime(sprintf('+%d seconds', $delay));

            $this->notificationQueue->scheduleRetry(
                $notification->id,
                $nextAttemptAt,
                $e->getMessage()
            );
            $this->retried += 1;
            return;
        } catch (NotificationFailedException $e) {
            $this->errors += 1;
            $this->dead += 1;
            $this->logFailure('Permanent', $notification, $e->getMessage());
            $this->notificationQueue->markDead($notification->id, $e->getMessage());
            return;
        } catch (Throwable $e) {
            $this->errors += 1;
            $this->dead += 1;
            $this->logFailure('Unexpected', $notification, $e->getMessage());
            $this->notificationQueue->markDead($notification->id, $e->getMessage());
            return;
        }

        $this->notificationQueue->markSent($notification->id);
        $this->sent += 1;
    }

    private function send(ClaimedNotification $notification): void
    {
        if ($notification->channel !== NotificationChannel::DISCORD) {
            throw new NotificationFailedException(
                'Unsupported notification channel: ' . $notification->channel->value
            );
        }

        $this->discordNotificationSender->send($notification->content);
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
