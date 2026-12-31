<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Entity\SharedList;
use App\Entity\SharedListItem;
use App\Entity\Show;
use App\Entity\User;
use App\Enum\NotificationTime;
use App\Exception\NotFoundException;
use App\Exception\UnverifiedUserException;
use App\Exception\ValidationException;
use App\Services\SharedListService;
use DateTime;
use DI\Container;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\TestCase;

final class SharedListServiceTest extends TestCase
{
    private Container $container;
    private EntityManager $entityManager;
    private SharedListService $service;
    private int $tvMazeId = 5000;

    public function setUp(): void
    {
        exec('./bin/doctrine migrations:migrate --no-interaction', $_, $result);
        if ($result > 0) {
            $this->fail('running migrations failed' . PHP_EOL);
        }

        require_once __DIR__ . '/../../configs/path_constants.php';
        $this->container = require CONFIG_PATH . '/container/container.php';
        $this->entityManager = $this->container->get(EntityManager::class);
        $this->service = $this->container->get(SharedListService::class);
    }

    public function testCreateAssignsContiguousPositionsInGivenOrderAndNormalizesInput(): void
    {
        $user = $this->createUser();
        $showA = $this->createShow('Show A');
        $showB = $this->createShow('Show B');
        $showC = $this->createShow('Show C');

        $list = $this->service->create(
            $user,
            '  My December list  ',
            '  Shows I am watching  ',
            [$showC->getId(), (string) $showA->getId(), $showB->getId(), $showC->getId()]
        );

        $this->assertSame('My December list', $list->getTitle());
        $this->assertSame('Shows I am watching', $list->getDescription());
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{22}$/', $list->getToken());

        $items = $this->service->getItems($list);
        $this->assertSame(
            [$showC->getId(), $showA->getId(), $showB->getId()],
            array_map(fn (SharedListItem $item) => $item->getShow()->getId(), $items)
        );
        $this->assertSame(
            [0, 1, 2],
            array_map(fn (SharedListItem $item) => $item->getPosition(), $items)
        );

        $second = $this->service->create($user, 'Second list', '   ', [$showA->getId()]);
        $this->assertNull($second->getDescription());
        $this->assertNotSame($list->getToken(), $second->getToken());
    }

    public function testCreateRejectsEmptyUnknownAndMalformedShowIds(): void
    {
        $user = $this->createUser();
        $show = $this->createShow('Show A');

        $cases = [
            [],
            [999999],
            [$show->getId(), 999999],
            ['not-a-number'],
            [0],
            [-5],
        ];

        foreach ($cases as $showIds) {
            try {
                $this->service->create($user, 'List', null, $showIds);
                $this->fail('Expected ValidationException for show ids: ' . json_encode($showIds));
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('shows', $e->errors);
            }
        }

        $this->assertSame(0, $this->service->countForUser($user));
    }

    public function testCreateEnforcesFiveListLimit(): void
    {
        $user = $this->createUser();
        $show = $this->createShow('Show A');

        for ($i = 1; $i <= 5; $i++) {
            $this->service->create($user, 'List ' . $i, null, [$show->getId()]);
        }

        try {
            $this->service->create($user, 'List 6', null, [$show->getId()]);
            $this->fail('Expected ValidationException for the list limit');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lists', $e->errors);
        }

        $this->assertSame(5, $this->service->countForUser($user));
    }

    public function testCreateIsUnlimitedForProUsers(): void
    {
        $user = $this->createUser('pro@example.com');
        $show = $this->createShow('Show A');

        for ($i = 1; $i <= 6; $i++) {
            $this->service->create($user, 'List ' . $i, null, [$show->getId()]);
        }

        $this->assertSame(6, $this->service->countForUser($user));
    }

    public function testFormerProOverTheLimitIsToldHowManyListsToDelete(): void
    {
        $user = $this->createUser('pro@example.com');
        $show = $this->createShow('Show A');

        for ($i = 1; $i <= 6; $i++) {
            $this->service->create($user, 'List ' . $i, null, [$show->getId()]);
        }

        $user->setEmail('former-pro@example.com');
        $this->entityManager->flush();

        try {
            $this->service->create($user, 'List 7', null, [$show->getId()]);
            $this->fail('Expected ValidationException for the list limit');
        } catch (ValidationException $e) {
            $this->assertSame(
                [
                    'Free accounts can have up to 5 shared lists. '
                    . 'You have 6, so delete 2 lists before creating a new one.',
                ],
                $e->errors['lists']
            );
        }

        $this->assertSame(6, $this->service->countForUser($user));
    }

    public function testCreateAndMutationsRequireAVerifiedUser(): void
    {
        $unverified = $this->createUser('unverified@example.com', false);
        $verified = $this->createUser();
        $show = $this->createShow('Show A');
        $list = $this->service->create($verified, 'List', null, [$show->getId()]);

        $calls = [
            fn () => $this->service->create($unverified, 'List', null, [$show->getId()]),
            fn () => $this->service->updateDetails($unverified, $list->getId(), 'New title', null),
            fn () => $this->service->reorder($unverified, $list->getId(), [$show->getId()]),
            fn () => $this->service->addShow($unverified, $list->getId(), $show->getId()),
            fn () => $this->service->removeShow($unverified, $list->getId(), $show->getId()),
            fn () => $this->service->delete($unverified, $list->getId()),
        ];

        foreach ($calls as $call) {
            try {
                $call();
                $this->fail('Expected UnverifiedUserException');
            } catch (UnverifiedUserException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(1, $this->service->countForUser($verified));
    }

    public function testValidatesTitleAndDescription(): void
    {
        $user = $this->createUser();
        $show = $this->createShow('Show A');

        $cases = [
            ['', null, 'title'],
            ['   ', null, 'title'],
            [str_repeat('a', 81), null, 'title'],
            ['List', str_repeat('a', 501), 'description'],
        ];

        foreach ($cases as [$title, $description, $field]) {
            try {
                $this->service->create($user, $title, $description, [$show->getId()]);
                $this->fail('Expected ValidationException for field ' . $field);
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors);
            }
        }

        $list = $this->service->create($user, str_repeat('a', 80), str_repeat('b', 500), [$show->getId()]);
        $this->assertSame(80, strlen($list->getTitle()));
        $this->assertSame(500, strlen($list->getDescription()));
    }

    public function testUpdateDetailsAndOwnershipIsolation(): void
    {
        $owner = $this->createUser('owner@example.com');
        $other = $this->createUser('other@example.com');
        $show = $this->createShow('Show A');

        $list = $this->service->create($owner, 'Original', 'Old note', [$show->getId()]);
        $token = $list->getToken();

        $updated = $this->service->updateDetails($owner, $list->getId(), 'Updated', null);

        $this->assertSame('Updated', $updated->getTitle());
        $this->assertNull($updated->getDescription());
        $this->assertSame($token, $updated->getToken());

        try {
            $this->service->getOwned($other, $list->getId());
            $this->fail('Expected NotFoundException for another user');
        } catch (NotFoundException) {
            $this->addToAssertionCount(1);
        }

        try {
            $this->service->updateDetails($other, $list->getId(), 'Hijack', null);
            $this->fail('Expected NotFoundException for another user');
        } catch (NotFoundException) {
            $this->addToAssertionCount(1);
        }

        try {
            $this->service->getOwned($owner, 999999);
            $this->fail('Expected NotFoundException for missing list');
        } catch (NotFoundException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame($list->getId(), $this->service->getOwnedByToken($owner, $token)->getId());

        try {
            $this->service->getOwnedByToken($other, $token);
            $this->fail('Expected NotFoundException for another user by token');
        } catch (NotFoundException) {
            $this->addToAssertionCount(1);
        }

        try {
            $this->service->getOwnedByToken($owner, 'missing-token');
            $this->fail('Expected NotFoundException for missing token');
        } catch (NotFoundException) {
            $this->addToAssertionCount(1);
        }

        $reloaded = $this->entityManager->find(SharedList::class, $list->getId());
        $this->assertSame('Updated', $reloaded->getTitle());
    }

    public function testFindByTokenListQueriesAndDelete(): void
    {
        $user = $this->createUser();
        $other = $this->createUser('other@example.com');
        $showA = $this->createShow('Show A');
        $showB = $this->createShow('Show B');

        $first = $this->service->create($user, 'First', null, [$showA->getId(), $showB->getId()]);
        $second = $this->service->create($user, 'Second', null, [$showA->getId()]);
        $first->setCreatedAt(new DateTime('-1 day'));
        $this->entityManager->flush();

        $this->assertSame($first->getId(), $this->service->findByToken($first->getToken())->getId());
        $this->assertNull($this->service->findByToken('does-not-exist'));

        $lists = $this->service->getListsForUser($user);
        $this->assertSame([$second->getId(), $first->getId()], array_map(fn (SharedList $l) => $l->getId(), $lists));
        $this->assertSame(2, $this->service->countForUser($user));
        $this->assertSame(2, $this->service->countItems($first));

        try {
            $this->service->delete($other, $first->getId());
            $this->fail('Expected NotFoundException for another user');
        } catch (NotFoundException) {
            $this->addToAssertionCount(1);
        }

        $this->service->delete($user, $first->getId());

        $this->assertNull($this->service->findByToken($first->getToken()));
        $this->assertSame(0, $this->service->countItems($first));
        $this->assertSame(1, $this->service->countForUser($user));
    }

    public function testReorder(): void
    {
        $user = $this->createUser();
        $showA = $this->createShow('Show A');
        $showB = $this->createShow('Show B');
        $showC = $this->createShow('Show C');

        $list = $this->service->create($user, 'List', null, [$showA->getId(), $showB->getId(), $showC->getId()]);

        $this->service->reorder($user, $list->getId(), [$showC->getId(), $showA->getId(), $showB->getId()]);

        $this->assertSame(
            [$showC->getId(), $showA->getId(), $showB->getId()],
            array_map(fn (SharedListItem $item) => $item->getShow()->getId(), $this->service->getItems($list))
        );
        $this->assertSame(
            [0, 1, 2],
            array_map(fn (SharedListItem $item) => $item->getPosition(), $this->service->getItems($list))
        );

        $invalidOrders = [
            [$showC->getId(), $showA->getId()],
            [$showC->getId(), $showA->getId(), $showB->getId(), 999999],
            [$showC->getId(), $showC->getId(), $showA->getId()],
            [],
        ];

        foreach ($invalidOrders as $order) {
            try {
                $this->service->reorder($user, $list->getId(), $order);
                $this->fail('Expected ValidationException for order: ' . json_encode($order));
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('shows', $e->errors);
            }
        }

        $this->entityManager->clear();
        $items = $this->service->getItems($this->entityManager->find(SharedList::class, $list->getId()));
        $this->assertSame(
            [$showC->getId(), $showA->getId(), $showB->getId()],
            array_map(fn (SharedListItem $item) => $item->getShow()->getId(), $items)
        );
    }

    public function testAddShowAppendsAtTheEndAndIgnoresDuplicates(): void
    {
        $user = $this->createUser();
        $showA = $this->createShow('Show A');
        $showB = $this->createShow('Show B');
        $showC = $this->createShow('Show C');

        $list = $this->service->create($user, 'List', null, [$showA->getId()]);

        $this->service->addShow($user, $list->getId(), $showC->getId());
        $this->service->addShow($user, $list->getId(), $showB->getId());
        $this->service->addShow($user, $list->getId(), $showC->getId());

        $items = $this->service->getItems($list);
        $this->assertSame(
            [$showA->getId(), $showC->getId(), $showB->getId()],
            array_map(fn (SharedListItem $item) => $item->getShow()->getId(), $items)
        );
        $this->assertSame([0, 1, 2], array_map(fn (SharedListItem $item) => $item->getPosition(), $items));

        foreach ([999999, 0, -1] as $showId) {
            try {
                $this->service->addShow($user, $list->getId(), $showId);
                $this->fail('Expected ValidationException for show id ' . $showId);
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('shows', $e->errors);
            }
        }
    }

    public function testRemoveShowCompactsPositionsAndKeepsAtLeastOneShow(): void
    {
        $user = $this->createUser();
        $showA = $this->createShow('Show A');
        $showB = $this->createShow('Show B');
        $showC = $this->createShow('Show C');

        $list = $this->service->create($user, 'List', null, [$showA->getId(), $showB->getId(), $showC->getId()]);

        $this->service->removeShow($user, $list->getId(), $showB->getId());

        $items = $this->service->getItems($list);
        $this->assertSame(
            [$showA->getId(), $showC->getId()],
            array_map(fn (SharedListItem $item) => $item->getShow()->getId(), $items)
        );
        $this->assertSame([0, 1], array_map(fn (SharedListItem $item) => $item->getPosition(), $items));

        try {
            $this->service->removeShow($user, $list->getId(), $showB->getId());
            $this->fail('Expected NotFoundException for a show not in the list');
        } catch (NotFoundException) {
            $this->addToAssertionCount(1);
        }

        $this->service->removeShow($user, $list->getId(), $showA->getId());
        $this->assertSame([0], array_map(
            fn (SharedListItem $item) => $item->getPosition(),
            $this->service->getItems($list)
        ));

        try {
            $this->service->removeShow($user, $list->getId(), $showC->getId());
            $this->fail('Expected ValidationException when removing the last show');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('shows', $e->errors);
        }

        $this->assertSame(1, $this->service->countItems($list));
    }

    public function testCascadesOnUserShowAndListDeletion(): void
    {
        $connection = $this->entityManager->getConnection();

        $user = $this->createUser('cascade@example.com');
        $showA = $this->createShow('Show A');
        $showB = $this->createShow('Show B');

        $list = $this->service->create($user, 'List 1', null, [$showA->getId(), $showB->getId()]);
        $this->service->create($user, 'List 2', null, [$showA->getId()]);

        $this->entityManager->remove($showA);
        $this->entityManager->flush();
        $this->entityManager->clear();

        // List 1 keeps Show B; List 2's only show was Show A, which was deleted.
        $this->assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM shared_list_items'));
        $this->assertSame(2, (int) $connection->fetchOne('SELECT COUNT(*) FROM shared_lists'));

        $reloadedUser = $this->entityManager->find(User::class, $user->getId());
        $this->entityManager->remove($reloadedUser);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $this->assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM shared_list_items'));
        $this->assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM shared_lists'));

        // Deleting a list removes its items.
        $user2 = $this->createUser('cascade2@example.com');
        $showC = $this->createShow('Show C');
        $list2 = $this->service->create($user2, 'List 3', null, [$showC->getId()]);
        $this->service->delete($user2, $list2->getId());

        $this->assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM shared_list_items'));
        $this->assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM shared_lists'));
    }

    public function tearDown(): void
    {
        exec('./bin/doctrine orm:schema-tool:drop --full-database --force', $_, $result);
        if ($result > 0) {
            $this->fail('db teardown failed' . PHP_EOL);
        }
    }

    private function createUser(string $email = 'user@example.com', bool $verified = true): User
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
        $show->setTvMazeId(++$this->tvMazeId);
        $show->setName($name);
        $show->setGenres(['Drama']);
        $show->setStatus('running');
        $show->setWeight(100);
        $show->setCreatedAt(new DateTime());
        $show->setUpdatedAt(new DateTime());

        $this->entityManager->persist($show);
        $this->entityManager->flush();

        return $show;
    }
}
