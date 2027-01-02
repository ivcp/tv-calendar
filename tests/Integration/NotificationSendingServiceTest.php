<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Config;
use App\DataObjects\NotificationMessage;
use App\DataObjects\QueuedNotification;
use App\Enum\NotificationChannel;
use App\Exception\NotificationFailedException;
use App\Exception\RetryableNotificationException;
use App\Notifications\DiscordNotificationSender;
use App\Notifications\NotificationSenderInterface;
use App\Notifications\NotificationSenderRegistry;
use App\Services\NotificationQueue;
use App\Services\NotificationRateLimiter;
use App\Services\NotificationSendingService;
use App\Services\WebhookService;
use DI\Container;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManager;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\Promise;
use GuzzleHttp\Promise\PromiseInterface;
use PHPUnit\Framework\TestCase;

final class NotificationSendingServiceTest extends TestCase
{
    private Container $container;
    private EntityManager $entityManager;
    private Connection $connection;
    private NotificationQueue $queue;
    private Config $config;

    public function setUp(): void
    {
        exec('./bin/doctrine migrations:migrate --no-interaction', $_, $result);
        if ($result > 0) {
            $this->fail('running migrations failed' . PHP_EOL);
        }

        require_once __DIR__ . '/../../configs/path_constants.php';
        $this->container = require CONFIG_PATH . '/container/container.php';
        $this->entityManager = $this->container->get(EntityManager::class);
        $this->connection = $this->entityManager->getConnection();
        $this->queue = $this->container->get(NotificationQueue::class);
        $this->config = $this->container->get(Config::class);
        $this->connection->executeStatement('DELETE FROM notifications');
    }

    public function testSendsDueNotificationAndMarksItSent(): void
    {
        $id = $this->enqueue(time() - 60);
        $sender = $this->createMock(DiscordNotificationSender::class);
        $sender->expects($this->once())
            ->method('sendAsync')
            ->with($this->callback(
                fn (NotificationMessage $message): bool => $message->address === 'address-1'
                    && $message->title === 'title'
                    && $message->message === 'message'
                    && $message->showLink === 'https://example.com/shows/1'
            ))
            ->willReturn(Create::promiseFor(null));

        $this->makeService($sender)->run();

        $row = $this->row($id);
        $this->assertSame('sent', $row['status']);
        $this->assertSame(1, (int) $row['attempts']);
        $this->assertNull($row['claimed_at']);
        $this->assertNull($row['last_error']);
    }

    public function testOldDuePendingNotificationsAreNotDeletedBeforeSending(): void
    {
        $id = $this->enqueue(time() - 3600);
        $sender = $this->createMock(DiscordNotificationSender::class);
        $sender->expects($this->once())->method('sendAsync')->willReturn(Create::promiseFor(null));

        $this->makeService($sender)->run();

        $this->assertSame('sent', $this->row($id)['status']);
    }

    public function testFutureNotificationStaysPending(): void
    {
        $id = $this->enqueue(time() + 3600);
        $sender = $this->createMock(DiscordNotificationSender::class);
        $sender->expects($this->never())->method('sendAsync');

        $this->makeService($sender)->run();

        $row = $this->row($id);
        $this->assertSame('pending', $row['status']);
        $this->assertSame(0, (int) $row['attempts']);
    }

    public function testRetryableFailureUsesProviderRetryAfter(): void
    {
        $id = $this->enqueue(time() - 60);
        $sender = $this->createMock(DiscordNotificationSender::class);
        $sender->method('sendAsync')
            ->willReturn(Create::rejectionFor(new RetryableNotificationException('rate limited', 120)));

        $this->makeService($sender)->run();

        $row = $this->row($id);
        $this->assertSame('pending', $row['status']);
        $this->assertSame(1, (int) $row['attempts']);
        $this->assertNull($row['claimed_at']);
        $this->assertSame('rate limited', $row['last_error']);
        $secondsUntil = (int) round((float) $this->connection->fetchOne(
            'SELECT EXTRACT(EPOCH FROM next_attempt_at - now()) FROM notifications WHERE id = ?',
            [$id]
        ));
        $this->assertGreaterThanOrEqual(118, $secondsUntil);
        $this->assertLessThanOrEqual(122, $secondsUntil);
    }

    public function testRetryableFailureWithoutRetryAfterUsesExponentialBackoff(): void
    {
        $id = $this->enqueue(time() - 60);
        $sender = $this->createMock(DiscordNotificationSender::class);
        $sender->method('sendAsync')
            ->willReturn(Create::rejectionFor(new RetryableNotificationException('server error')));

        $this->makeService($sender)->run();

        $row = $this->row($id);
        $this->assertSame('pending', $row['status']);
        $secondsUntil = (int) round((float) $this->connection->fetchOne(
            'SELECT EXTRACT(EPOCH FROM next_attempt_at - now()) FROM notifications WHERE id = ?',
            [$id]
        ));
        $this->assertGreaterThanOrEqual(28, $secondsUntil);
        $this->assertLessThanOrEqual(32, $secondsUntil);
    }

    public function testPermanentFailureMarksDeadAndAlertsOnce(): void
    {
        $firstId = $this->enqueue(time() - 60, 'address-1');
        $secondId = $this->enqueue(time() - 60, 'address-2');
        $sender = $this->createMock(DiscordNotificationSender::class);
        $sender->expects($this->exactly(2))
            ->method('sendAsync')
            ->willReturn(Create::rejectionFor(new NotificationFailedException('invalid webhook')));

        $webhook = $this->createMock(WebhookService::class);
        $webhook->expects($this->once())->method('send');

        $this->makeService($sender, $webhook)->run();

        foreach ([$firstId, $secondId] as $id) {
            $row = $this->row($id);
            $this->assertSame('dead', $row['status']);
            $this->assertSame(1, (int) $row['attempts']);
            $this->assertSame('invalid webhook', $row['last_error']);
        }
    }

    public function testMaxAttemptsMarksDead(): void
    {
        $id = $this->enqueue(time() - 60);
        $this->connection->executeStatement('UPDATE notifications SET attempts = 4 WHERE id = ?', [$id]);
        $sender = $this->createMock(DiscordNotificationSender::class);
        $sender->method('sendAsync')
            ->willReturn(Create::rejectionFor(new RetryableNotificationException('still failing')));

        $this->makeService($sender)->run();

        $row = $this->row($id);
        $this->assertSame('dead', $row['status']);
        $this->assertSame(5, (int) $row['attempts']);
    }

    public function testRecoversStaleClaimsAndMarksExhaustedOnesDead(): void
    {
        $recoverableId = $this->enqueue(time() - 60);
        $exhaustedId = $this->enqueue(time() - 60);
        $recentId = $this->enqueue(time() - 60);

        $this->connection->executeStatement(
            "UPDATE notifications
             SET status = 'processing', claimed_at = now() - interval '10 minutes', attempts = 1
             WHERE id = ?",
            [$recoverableId]
        );
        $this->connection->executeStatement(
            "UPDATE notifications
             SET status = 'processing', claimed_at = now() - interval '10 minutes', attempts = 5
             WHERE id = ?",
            [$exhaustedId]
        );
        $this->connection->executeStatement(
            "UPDATE notifications
             SET status = 'processing', claimed_at = now(), attempts = 1
             WHERE id = ?",
            [$recentId]
        );

        $recovered = $this->queue->recoverStaleClaims(5, 300);

        $this->assertSame(2, $recovered);
        $recoverable = $this->row($recoverableId);
        $this->assertSame('pending', $recoverable['status']);
        $this->assertNull($recoverable['claimed_at']);
        $this->assertSame('Worker claim timed out', $recoverable['last_error']);
        $this->assertNotNull($recoverable['next_attempt_at']);

        $exhausted = $this->row($exhaustedId);
        $this->assertSame('dead', $exhausted['status']);
        $this->assertNull($exhausted['claimed_at']);

        $recent = $this->row($recentId);
        $this->assertSame('processing', $recent['status']);
    }

    public function testPrunesOnlyOldSentAndDeadRows(): void
    {
        $oldSentId = $this->enqueue(time() - 3600);
        $oldDeadId = $this->enqueue(time() - 3600);
        $oldPendingId = $this->enqueue(time() - 3600);
        $recentSentId = $this->enqueue(time() - 60);

        $this->connection->executeStatement(
            "UPDATE notifications
             SET status = 'sent', updated_at = now() - interval '2 days'
             WHERE id = ?",
            [$oldSentId]
        );
        $this->connection->executeStatement(
            "UPDATE notifications
             SET status = 'dead', updated_at = now() - interval '8 days'
             WHERE id = ?",
            [$oldDeadId]
        );
        $this->connection->executeStatement(
            "UPDATE notifications
             SET status = 'pending', updated_at = now() - interval '30 days'
             WHERE id = ?",
            [$oldPendingId]
        );
        $this->connection->executeStatement(
            "UPDATE notifications SET status = 'sent', updated_at = now() WHERE id = ?",
            [$recentSentId]
        );

        $pruned = $this->queue->prune(
            new \DateTime('-1 day'),
            new \DateTime('-7 days')
        );

        $this->assertSame(2, $pruned);
        $this->assertSame(
            [$oldPendingId, $recentSentId],
            array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM notifications ORDER BY id'))
        );
    }

    public function testRespectsBoundedConcurrency(): void
    {
        for ($i = 1; $i <= 8; $i++) {
            $this->enqueue(time() - 60, 'address-' . $i);
        }

        $state = (object) ['active' => 0, 'maxActive' => 0];
        $sender = new class($state) implements NotificationSenderInterface {
            public function __construct(private readonly object $state)
            {
            }

            public function send(NotificationMessage $content): void
            {
                $this->sendAsync($content)->wait();
            }

            public function sendAsync(NotificationMessage $content): PromiseInterface
            {
                $this->state->active += 1;
                $this->state->maxActive = max($this->state->maxActive, $this->state->active);
                $state = $this->state;

                $promise = new Promise(static function () use ($state, &$promise): void {
                    $state->active -= 1;
                    $promise->resolve(null);
                });

                return $promise;
            }

            public function rateLimitKey(NotificationMessage $content): string
            {
                return hash('sha256', $content->address);
            }
        };

        $this->makeService($sender)->run();

        $this->assertGreaterThan(1, $state->maxActive);
        $this->assertLessThanOrEqual(5, $state->maxActive);
        $this->assertSame(
            8,
            (int) $this->connection->fetchOne("SELECT COUNT(*) FROM notifications WHERE status = 'sent'")
        );
    }

    public function testDefersNotificationsWhenDestinationRateLimitIsExceeded(): void
    {
        for ($i = 0; $i < 7; $i++) {
            $this->enqueue(time() - 60, 'address-1');
        }

        $sender = $this->createMock(DiscordNotificationSender::class);
        $sender->method('rateLimitKey')->willReturn('shared-destination');
        $sender->expects($this->exactly(5))
            ->method('sendAsync')
            ->willReturn(Create::promiseFor(null));

        $webhook = $this->createMock(WebhookService::class);
        $webhook->expects($this->never())->method('send');

        $this->makeService($sender, $webhook)->run();

        $this->assertSame(
            5,
            (int) $this->connection->fetchOne("SELECT COUNT(*) FROM notifications WHERE status = 'sent'")
        );
        $this->assertSame(2, $this->queue->countPending());

        $deferred = $this->connection->fetchAllAssociative(
            "SELECT * FROM notifications WHERE status = 'pending'"
        );
        $this->assertCount(2, $deferred);

        foreach ($deferred as $row) {
            $this->assertSame(0, (int) $row['attempts']);
            $this->assertNull($row['claimed_at']);
            $this->assertGreaterThan(
                0.0,
                (float) $this->connection->fetchOne(
                    'SELECT EXTRACT(EPOCH FROM next_attempt_at - now()) FROM notifications WHERE id = ?',
                    [$row['id']]
                )
            );
        }
    }

    public function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->connection->executeStatement('DELETE FROM notifications');
        }
    }

    private function enqueue(int $scheduledTimestamp, string $address = 'address-1'): int
    {
        $this->queue->enqueueBatch([
            new QueuedNotification(
                NotificationChannel::DISCORD,
                new NotificationMessage($address, 'title', 'message', 'https://example.com/shows/1'),
                $scheduledTimestamp
            ),
        ]);

        return (int) $this->connection->fetchOne('SELECT MAX(id) FROM notifications');
    }

    private function row(int $id): array
    {
        return $this->connection->fetchAssociative('SELECT * FROM notifications WHERE id = ?', [$id]);
    }

    private function makeService(
        NotificationSenderInterface $sender,
        ?WebhookService $webhook = null
    ): NotificationSendingService {
        return new NotificationSendingService(
            $this->entityManager,
            $this->queue,
            new NotificationSenderRegistry([
                NotificationChannel::DISCORD->value => $sender,
            ]),
            new NotificationRateLimiter(),
            $webhook ?? $this->createStub(WebhookService::class),
            $this->config
        );
    }
}
