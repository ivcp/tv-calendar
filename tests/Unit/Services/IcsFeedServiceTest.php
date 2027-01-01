<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Config;
use App\Entity\User;
use App\Exception\UnverifiedUserException;
use App\Exception\ValidationException;
use App\Services\EntitlementService;
use App\Services\IcsCalendarRenderer;
use App\Services\IcsFeedService;
use App\Services\ShowPageService;
use App\Services\ShowService;
use DateTime;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Result;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class IcsFeedServiceTest extends TestCase
{
    private EntityManager&MockObject $entityManager;
    private EntityRepository&MockObject $userRepository;
    private ShowService&MockObject $showService;
    private Config $config;

    /** @var array{sql: string, params: array<int, mixed>, types: array<int, mixed>}|null */
    private ?array $capturedQuery = null;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManager::class);
        $this->userRepository = $this->createMock(EntityRepository::class);
        $this->showService = $this->createMock(ShowService::class);
        $this->showService->method('slugify')->willReturnCallback(
            fn(string $name): string => strtolower(str_replace(' ', '-', $name))
        );
        $this->entityManager->method('getRepository')->with(User::class)->willReturn($this->userRepository);
        $this->config = $this->config();
    }

    public function testGuestAndFreeUsersCannotUseTheFeed(): void
    {
        $service = $this->service();

        $this->assertFalse($service->canUse(null));
        $this->assertFalse($service->canUse($this->user('free@example.com')));
        $this->assertTrue($service->canUse($this->user('pro@example.com')));
    }

    public function testGeneratesAUrlSafeTokenAndPersistsTheUser(): void
    {
        $user = $this->user('pro@example.com');
        $this->userRepository->expects($this->once())->method('findOneBy')->willReturn(null);
        $this->entityManager->expects($this->once())->method('persist')->with($user);
        $this->entityManager->expects($this->once())->method('flush');

        $token = $this->service()->generateToken($user);

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{32}$/', $token);
        $this->assertSame($token, $user->getIcsToken());
    }

    public function testResetReplacesTheExistingToken(): void
    {
        $user = $this->user('pro@example.com');
        $user->setIcsToken('old-token');
        $this->userRepository->method('findOneBy')->willReturn(null);
        $this->entityManager->expects($this->once())->method('flush');

        $token = $this->service()->resetToken($user);

        $this->assertNotSame('old-token', $token);
        $this->assertSame($token, $user->getIcsToken());
    }

    public function testDisableClearsTheToken(): void
    {
        $user = $this->user('pro@example.com');
        $user->setIcsToken('some-token');
        $this->entityManager->expects($this->once())->method('persist')->with($user);
        $this->entityManager->expects($this->once())->method('flush');

        $this->service()->disable($user);

        $this->assertNull($user->getIcsToken());
    }

    public function testGenerateRequiresPro(): void
    {
        $user = $this->user('free@example.com');
        $this->entityManager->expects($this->never())->method('persist');
        $this->entityManager->expects($this->never())->method('flush');

        $this->expectException(ValidationException::class);

        $this->service()->generateToken($user);
    }

    public function testDisableRequiresPro(): void
    {
        $user = $this->user('free@example.com');

        $this->expectException(ValidationException::class);

        $this->service()->disable($user);
    }

    public function testGenerateRequiresVerifiedEmail(): void
    {
        $user = $this->user('pro@example.com', verified: false);
        $this->entityManager->expects($this->never())->method('persist');

        $this->expectException(UnverifiedUserException::class);

        $this->service()->generateToken($user);
    }

    public function testFindsAUserByToken(): void
    {
        $user = $this->user('pro@example.com');
        $this->userRepository->expects($this->once())
            ->method('findOneBy')
            ->with(['icsToken' => 'abc123'])
            ->willReturn($user);

        $this->assertSame($user, $this->service()->findUserByToken('abc123'));
        $this->assertNull($this->service()->findUserByToken(''));
    }

    public function testBuildsFeedUrlFromTokenAndAppUrl(): void
    {
        $service = $this->service();
        $user = $this->user('pro@example.com');

        $this->assertNull($service->getFeedUrl($user));

        $user->setIcsToken('abc123');

        $this->assertSame('https://tv-calendar.test/ics/abc123.ics', $service->getFeedUrl($user));
    }

    public function testBuildFeedReturnsNullForNonProUsers(): void
    {
        $this->entityManager->expects($this->never())->method('getConnection');

        $this->assertNull($this->service()->buildFeed($this->user('free@example.com')));
    }

    public function testBuildFeedRendersCalendarForProUser(): void
    {
        $user = $this->user('pro@example.com', id: 9);
        $this->mockEpisodes([$this->row()]);

        $body = $this->service()->buildFeed(
            $user,
            new DateTimeImmutable('2027-01-10T12:00:00Z')
        );

        $this->assertIsString($body);
        $this->assertNotNull($this->capturedQuery);
        $this->assertStringContainsString('BEGIN:VCALENDAR', $body);
        $this->assertStringContainsString('UID:episode-4242@tv-calendar.test', $body);
        $this->assertStringContainsString('SUMMARY:Severance S1 E2 - Pilot', $body);
    }

    public function testGetEpisodesQueriesWindowWithoutNotificationsFilter(): void
    {
        $user = $this->user('pro@example.com', id: 9);
        $this->mockEpisodes([$this->row()]);

        $rows = $this->service()->getEpisodes($user, new DateTimeImmutable('2027-01-10T12:00:00Z'));
        $captured = $this->capturedQuery;
        $this->assertNotNull($captured);

        $this->assertStringNotContainsString('notifications_enabled', $captured['sql']);
        $this->assertStringContainsString('ORDER BY e.airstamp ASC, s.id ASC, e.id ASC LIMIT ?', $captured['sql']);
        $this->assertSame(9, $captured['params'][0]);
        $this->assertSame('2027-01-03T12:00:00+00:00', $captured['params'][1]);
        $this->assertSame('2027-04-10T12:00:00+00:00', $captured['params'][2]);
        $this->assertSame(2000, $captured['params'][3]);
        $this->assertSame(
            [ParameterType::INTEGER, ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER],
            $captured['types']
        );

        $this->assertSame(7, $rows[0]['show_id']);
        $this->assertSame('Episode summary', $rows[0]['summary']);
        $this->assertSame('severance', $rows[0]['show_slug']);
        $this->assertSame(45, $rows[0]['runtime']);
        $this->assertSame(1, $rows[0]['season']);
        $this->assertSame(2, $rows[0]['number']);
    }

    public function testGetEpisodesFiltersByNotificationsEnabledWhenEnabled(): void
    {
        $user = $this->user('pro@example.com', id: 9);
        $user->setIcsNotificationsOnly(true);
        $this->mockEpisodes([]);

        $this->service()->getEpisodes($user, new DateTimeImmutable('2027-01-10T12:00:00Z'));
        $captured = $this->capturedQuery;
        $this->assertNotNull($captured);

        $this->assertStringContainsString('AND us.notifications_enabled = true', $captured['sql']);
    }

    public function testSetNotificationsOnlyPersistsPreference(): void
    {
        $user = $this->user('pro@example.com');
        $this->entityManager->expects($this->once())->method('persist')->with($user);
        $this->entityManager->expects($this->once())->method('flush');

        $this->service()->setNotificationsOnly($user, true);

        $this->assertTrue($user->getIcsNotificationsOnly());
    }

    public function testSetNotificationsOnlyRequiresPro(): void
    {
        $user = $this->user('free@example.com');

        $this->expectException(ValidationException::class);

        $this->service()->setNotificationsOnly($user, true);
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    private function mockEpisodes(array $rows): void
    {
        $result = $this->createMock(Result::class);
        $result->method('fetchAllAssociative')->willReturn($rows);

        $connection = $this->createMock(Connection::class);
        $connection->expects($this->once())
            ->method('executeQuery')
            ->willReturnCallback(function (string $sql, array $params, array $types) use ($result): Result {
                $this->capturedQuery = ['sql' => $sql, 'params' => $params, 'types' => $types];

                return $result;
            });
        $this->entityManager->method('getConnection')->willReturn($connection);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(): array
    {
        return [
            'tv_maze_episode_id' => 4242,
            'name' => 'Pilot',
            'season' => 1,
            'number' => 2,
            'summary' => '<p>Episode summary</p>',
            'type' => 'regular',
            'airstamp' => '2027-01-02 03:00:00+00',
            'runtime' => 45,
            'updated_at' => '2027-01-01 10:00:00',
            'show_id' => 7,
            'show_name' => 'Severance',
            'show_runtime' => 50,
            'network_name' => 'Apple TV+',
            'web_channel_name' => null,
        ];
    }

    private function service(): IcsFeedService
    {
        return new IcsFeedService(
            $this->entityManager,
            $this->config,
            new EntitlementService($this->config),
            new ShowPageService($this->config),
            $this->showService,
            new IcsCalendarRenderer($this->config),
        );
    }

    private function config(): Config
    {
        return new Config([
            'app_name' => 'TV Show Calendar',
            'app_url' => 'https://tv-calendar.test',
            'pro' => [
                'unlock_all' => false,
                'emails' => ['pro@example.com'],
            ],
            'ics' => [
                'past_days' => 7,
                'future_days' => 90,
                'max_events' => 2000,
                'refresh_interval' => 'PT6H',
                'rate_limit' => [
                    'limit' => 120,
                    'window' => 3600,
                ],
            ],
        ]);
    }

    private function user(string $email, bool $verified = true, int $id = 1): User
    {
        $user = new User();
        $user->setEmail($email);
        $user->setVerifiedAt($verified ? new DateTime() : null);
        (new ReflectionProperty(User::class, 'id'))->setValue($user, $id);

        return $user;
    }
}
