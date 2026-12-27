<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Entity\Show;
use App\Entity\User;
use App\Entity\UserShows;
use App\Enum\NotificationTime;
use App\Services\UserShowsService;
use DateTime;
use DI\Container;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\TestCase;

final class UserShowsServiceTest extends TestCase
{
    private Container $container;
    private EntityManager $entityManager;
    private UserShowsService $service;

    public function setUp(): void
    {
        exec('./bin/doctrine migrations:migrate --no-interaction', $_, $result);
        if ($result > 0) {
            $this->fail('running migrations failed' . PHP_EOL);
        }

        require_once __DIR__ . '/../../configs/path_constants.php';
        $this->container = require CONFIG_PATH . '/container/container.php';
        $this->entityManager = $this->container->get(EntityManager::class);
        $this->service = $this->container->get(UserShowsService::class);
    }

    public function testGetShowsLastAddedFirstMatchesTheShowlistDefaultOrder(): void
    {
        $user = new User();
        $user->setEmail('user@example.com');
        $user->setPassword('12345678');
        $user->setStartOfWeekSunday(false);
        $user->setNotificationTime(NotificationTime::AIRTIME);
        $user->setVerifiedAt(new DateTime());
        $this->entityManager->persist($user);

        $oldShow = $this->createShow(9001, 'Old Show');
        $newShow = $this->createShow(9002, 'New Show');
        $middleShow = $this->createShow(9003, 'Middle Show');

        $this->addUserShow($user, $oldShow, '-3 days');
        $this->addUserShow($user, $newShow, '-1 day');
        $this->addUserShow($user, $middleShow, '-2 days');

        $shows = $this->service->getShowsLastAddedFirst($user);

        $this->assertSame(
            [$newShow->getId(), $middleShow->getId(), $oldShow->getId()],
            array_map(fn (Show $show) => $show->getId(), $shows)
        );
    }

    public function tearDown(): void
    {
        exec('./bin/doctrine orm:schema-tool:drop --full-database --force', $_, $result);
        if ($result > 0) {
            $this->fail('db teardown failed' . PHP_EOL);
        }
    }

    private function createShow(int $tvMazeId, string $name): Show
    {
        $show = new Show();
        $show->setTvMazeId($tvMazeId);
        $show->setName($name);
        $show->setGenres(['Drama']);
        $show->setStatus('running');
        $show->setWeight(100);
        $this->entityManager->persist($show);
        $this->entityManager->flush();

        return $show;
    }

    private function addUserShow(User $user, Show $show, string $createdAt): void
    {
        $userShow = new UserShows();
        $userShow->setUser($user);
        $userShow->setShow($show);
        $userShow->setCreatedAt(new DateTime($createdAt));
        $userShow->setUpdatedAt(new DateTime($createdAt));
        $this->entityManager->persist($userShow);
        $this->entityManager->flush();
    }
}
