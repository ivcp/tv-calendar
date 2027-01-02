<?php

declare(strict_types=1);

namespace App\Services;

use App\Config;
use App\DataObjects\ClaimedNotification;
use App\Exception\NotificationFailedException;
use App\Exception\RetryableNotificationException;
use App\Notifications\NotificationSenderInterface;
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
    private int $rateLimited = 0;
    private int $errors = 0;

    public function __construct(
        private readonly EntityManager $entityManager,
        private readonly NotificationQueue $notificationQueue,
        private readonly NotificationSenderRegistry $senderRegistry,
        private readonly NotificationRateLimiter $rateLimiter,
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
            $rateLimitConfig = $this->config->get('notifications.rate_limit', []);
            if (! is_array($rateLimitConfig)) {
                $rateLimitConfig = [];
            }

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

                $this->processBatch(
                    $batch,
                    $concurrency,
                    $maxAttempts,
                    $baseBackoff,
                    $maxBackoff,
                    $rateLimitConfig
                );
            } while (microtime(true) < $deadline);

            $pending = $this->notificationQueue->countPending();

            if ($this->errors > 0 || $recovered > 0) {
                echo <<<RESULT
        --------------------------
        NOTIFICATION SENDING SERVICE
        --
        CLAIMED: $this->claimed
        SENT: $this->sent
        RETRIED: $this->retried
        DEAD: $this->dead
        RATE LIMITED: $this->rateLimited
        RECOVERED: $recovered
        PRUNED: $pruned
        PENDING: $pending
        ERRORS: $this->errors
        --------------------------\n
        RESULT;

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
        int $maxBackoff,
        array $rateLimitConfig
    ): void {
        $notificationsById = [];

        foreach ($batch as $notification) {
            $notificationsById[$notification->id] = $notification;
        }

        $this->claimed += count($batch);

        $promises = (function () use ($batch, $rateLimitConfig) {
            foreach ($batch as $notification) {
                try {
                    $sender = $this->senderRegistry->get($notification->channel);
                    $retryAfter = $this->acquireRateLimit($notification, $sender, $rateLimitConfig);

                    if ($retryAfter !== null) {
                        $this->deferRateLimited($notification, $retryAfter);
                        continue;
                    }

                    $promise = $sender->sendAsync($notification->content);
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

            if ($reason->retryAfterSeconds !== null) {
                $this->blockDestination($notification, $reason->retryAfterSeconds);
            }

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

    private function acquireRateLimit(
        ClaimedNotification $notification,
        NotificationSenderInterface $sender,
        array $rateLimitConfig
    ): ?int {
        $channelConfig = $rateLimitConfig[$notification->channel->value] ?? null;

        if (! is_array($channelConfig)) {
            return null;
        }

        $destinationKey = $sender->rateLimitKey($notification->content);
        $rules = [];

        if (isset($channelConfig['global']) && is_array($channelConfig['global'])) {
            $rules[] = [$notification->channel->value . ':global', $channelConfig['global']];
        }

        if (isset($channelConfig['per_destination']) && is_array($channelConfig['per_destination'])) {
            $rules[] = [
                $notification->channel->value . ':destination:' . $destinationKey,
                $channelConfig['per_destination'],
            ];
        }

        $retryAfter = null;

        foreach ($rules as [$key, $rule]) {
            $capacity = max(1, (int) ($rule['capacity'] ?? 1));
            $refillPerSecond = max(0.0001, (float) ($rule['refill_per_second'] ?? 1.0));
            $decision = $this->rateLimiter->tryConsume($key, $capacity, $refillPerSecond);

            if (! $decision->allowed) {
                $retryAfter = max($retryAfter ?? 0, $decision->retryAfterSeconds);
            }
        }

        return $retryAfter;
    }

    private function deferRateLimited(ClaimedNotification $notification, int $retryAfterSeconds): void
    {
        $this->notificationQueue->deferRateLimited(
            $notification->id,
            new DateTime(sprintf('+%d seconds', max(1, $retryAfterSeconds)))
        );
        $this->rateLimited += 1;
    }

    private function blockDestination(ClaimedNotification $notification, int $seconds): void
    {
        try {
            $key = $this->senderRegistry
                ->get($notification->channel)
                ->rateLimitKey($notification->content);
        } catch (Throwable) {
            return;
        }

        $this->rateLimiter->block(
            $notification->channel->value . ':destination:' . $key,
            $seconds
        );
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
