<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Config;
use App\Entity\Episode;
use App\Entity\Show;
use App\Entity\User;
use App\Entity\UserShows;
use App\Enum\NotificationTime;
use App\Exception\UnverifiedUserException;
use App\Services\EntitlementService;
use App\Services\IcsCalendarRenderer;
use App\Services\IcsFeedService;
use App\Services\ShowPageService;
use App\Services\ShowService;
use DateTime;
use DateTimeImmutable;
use DI\Container;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\TestCase;

final class IcsFeedServiceTest extends TestCase
{
    private Container $container;
    private EntityManager $entityManager;
    private IcsFeedService $service;
    private int $tvMazeId = 9000;

    public function setUp(): void
    {
        exec('./bin/doctrine migrations:migrate --no-interaction', $_, $result);
        if ($result > 0) {
            $this->fail('running migrations failed' . PHP_EOL);
        }

        require_once __DIR__ . '/../../configs/path_constants.php';
        $this->container = require CONFIG_PATH . '/container/container.php';
        $this->entityManager = $this->container->get(EntityManager::class);
        $this->service = $this->container->get(IcsFeedService::class);
    }

    public function tearDown(): void
    {
        exec('./bin/doctrine orm:schema-tool:drop --full-database --force', $_, $result);
        if ($result > 0) {
            $this->fail('db teardown failed' . PHP_EOL);
        }
    }

    public function testFeedIncludesOnlySubscribedShowsWithinWindow(): void
    {
        $now = new DateTimeImmutable('2027-01-10T12:00:00Z');
        $user = $this->createUser('pro@example.com');
        $subscribedShow = $this->createShow('Subscribed Show');
        $otherShow = $this->createShow('Other Show');
        $this->subscribe($user, $subscribedShow);

        $this->createEpisode($subscribedShow, 'Near Past', $now->modify('-6 days'));
        $this->createEpisode($subscribedShow, 'Future', $now->modify('+80 days'));
        $this->createEpisode($subscribedShow, 'Too Old', $now->modify('-8 days'));
        $this->createEpisode($subscribedShow, 'Too Far', $now->modify('+91 days'));
        $this->createEpisode($subscribedShow, 'No Airstamp', null);
        $this->createEpisode($otherShow, 'Not Followed', $now->modify('+1 day'));

        $rows = $this->service->getEpisodes($user, $now);

        $this->assertSame(['Near Past', 'Future'], array_column($rows, 'name'));
        $this->assertSame('Episode summary', $rows[0]['summary']);
        $this->assertSame('subscribed-show', $rows[0]['show_slug']);

        $body = $this->service->buildFeed($user, $now);
        $this->assertIsString($body);
        $this->assertStringContainsString('SUMMARY:Subscribed Show S1 E1 - Near Past', $body);
        $this->assertStringContainsString('SUMMARY:Subscribed Show S1 E1 - Future', $body);
        $this->assertStringNotContainsString('Too Old', $body);
        $this->assertStringNotContainsString('Too Far', $body);
        $this->assertStringNotContainsString('Not Followed', $body);
        $this->assertStringContainsString('UID:episode-' . $this->firstEpisodeTvMazeId() . '@', $body);
    }

    public function testNotificationsOnlyFilterExcludesMutedShows(): void
    {
        $now = new DateTimeImmutable('2027-01-10T12:00:00Z');
        $user = $this->createUser('pro@example.com');
        $notifiedShow = $this->createShow('Notified Show');
        $mutedShow = $this->createShow('Muted Show');
        $this->subscribe($user, $notifiedShow, notificationsEnabled: true);
        $this->subscribe($user, $mutedShow, notificationsEnabled: false);
        $this->createEpisode($notifiedShow, 'Notified Episode', $now);
        $this->createEpisode($mutedShow, 'Muted Episode', $now);

        $this->assertSame(
            ['Notified Episode', 'Muted Episode'],
            array_column($this->service->getEpisodes($user, $now), 'name')
        );

        $this->service->setNotificationsOnly($user, true);

        $this->assertSame(
            ['Notified Episode'],
            array_column($this->service->getEpisodes($user, $now), 'name')
        );
    }

    public function testRemovingAShowRemovesItsEpisodesFromTheFeed(): void
    {
        $now = new DateTimeImmutable('2027-01-10T12:00:00Z');
        $user = $this->createUser('pro@example.com');
        $show = $this->createShow('Removable Show');
        $this->subscribe($user, $show);
        $this->createEpisode($show, 'Episode One', $now);

        $this->assertCount(1, $this->service->getEpisodes($user, $now));

        $userShow = $this->entityManager
            ->getRepository(UserShows::class)
            ->findOneBy(['user' => $user, 'show' => $show]);
        $this->entityManager->remove($userShow);
        $this->entityManager->flush();

        $this->assertSame([], $this->service->getEpisodes($user, $now));
    }

    public function testMaxEventsCapLimitsTheFeed(): void
    {
        $now = new DateTimeImmutable('2027-01-10T12:00:00Z');
        $user = $this->createUser('pro@example.com');
        $show = $this->createShow('Busy Show');
        $this->subscribe($user, $show);
        $this->createEpisode($show, 'First', $now->modify('+1 day'));
        $this->createEpisode($show, 'Second', $now->modify('+2 days'));

        $config = new Config([
            'app_name' => 'TV Show Calendar',
            'app_url' => 'https://tv-calendar.test',
            'pro' => [
                'unlock_all' => false,
                'emails' => ['pro@example.com'],
            ],
            'ics' => [
                'past_days' => 7,
                'future_days' => 90,
                'max_events' => 1,
                'refresh_interval' => 'PT6H',
                'rate_limit' => [
                    'limit' => 120,
                    'window' => 3600,
                ],
            ],
        ]);
        $service = new IcsFeedService(
            $this->entityManager,
            $config,
            new EntitlementService($config),
            $this->container->get(ShowPageService::class),
            $this->container->get(ShowService::class),
            new IcsCalendarRenderer($config),
        );

        $this->assertSame(
            ['First'],
            array_column($service->getEpisodes($user, $now), 'name')
        );
    }

    public function testDowngradePreservesTokenAndStopsFeedUntilUpgrade(): void
    {
        $now = new DateTimeImmutable('2027-01-10T12:00:00Z');
        $user = $this->createUser('pro@example.com');
        $show = $this->createShow('Show');
        $this->subscribe($user, $show);
        $this->createEpisode($show, 'Episode', $now);

        $token = $this->service->generateToken($user);
        $this->assertNotNull($this->service->buildFeed($user, $now));

        $user->setEmail('former-pro@example.com');
        $this->entityManager->flush();

        $this->assertFalse($this->service->canUse($user));
        $this->assertNull($this->service->buildFeed($user, $now));
        $this->assertSame($token, $user->getIcsToken());
        $this->assertSame($user->getId(), $this->service->findUserByToken($token)?->getId());

        $user->setEmail('pro@example.com');
        $this->entityManager->flush();

        $this->assertNotNull($this->service->buildFeed($user, $now));
        $this->assertSame($token, $user->getIcsToken());
    }

    public function testTokenGenerationRequiresVerifiedProUserAndResetRotates(): void
    {
        $verified = $this->createUser('pro@example.com');
        $token = $this->service->generateToken($verified);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{32}$/', $token);
        $this->assertSame($verified->getId(), $this->service->findUserByToken($token)?->getId());

        $rotated = $this->service->resetToken($verified);
        $this->assertNotSame($token, $rotated);
        $this->assertNull($this->service->findUserByToken($token));
        $this->assertSame($verified->getId(), $this->service->findUserByToken($rotated)?->getId());

        $this->service->disable($verified);
        $this->assertNull($verified->getIcsToken());
        $this->assertNull($this->service->findUserByToken($rotated));

        $verified->setVerifiedAt(null);
        $this->entityManager->flush();
        $this->expectException(UnverifiedUserException::class);
        $this->service->generateToken($verified);
    }

    private function firstEpisodeTvMazeId(): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne(
            "SELECT tv_maze_episode_id FROM episodes WHERE name = 'Near Past'"
        );
    }

    private function createUser(string $email, bool $verified = true): User
    {
        $user = new User();
        $user->setEmail($email);
        $user->setPassword('12345678');
        $user->setStartOfWeekSunday(false);
        $user->setNotificationTime(NotificationTime::AIRTIME);
        if ($verified) {
            $user->setVerifiedAt(new DateTime());
        }

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function createShow(string $name): Show
    {
        $show = new Show();
        $show->setTvMazeId($this->tvMazeId++);
        $show->setName($name);
        $show->setStatus('Running');
        $show->setWeight(100);
        $show->setRuntime(45);
        $show->setNetworkName('HBO');

        $this->entityManager->persist($show);
        $this->entityManager->flush();

        return $show;
    }

    private function createEpisode(Show $show, string $name, ?DateTimeImmutable $airstamp): Episode
    {
        $episode = new Episode();
        $episode->setTvMazeEpisodeId($this->tvMazeId++);
        $episode->setTvMazeShowId($show->getTvMazeId());
        $episode->setShow($show);
        $episode->setName($name);
        $episode->setSeason(1);
        $episode->setNumber(1);
        $episode->setType('regular');
        $episode->setSummary('<p>Episode summary</p>');
        $episode->setRuntime(45);
        if ($airstamp !== null) {
            $episode->setAirstamp(new DateTime($airstamp->format(DATE_ATOM)));
        }

        $this->entityManager->persist($episode);
        $this->entityManager->flush();

        return $episode;
    }

    private function subscribe(User $user, Show $show, bool $notificationsEnabled = true): UserShows
    {
        $userShow = new UserShows();
        $userShow->setUser($user);
        $userShow->setShow($show);
        $userShow->setNotificationsEnabled($notificationsEnabled);

        $this->entityManager->persist($userShow);
        $this->entityManager->flush();

        return $userShow;
    }
}
