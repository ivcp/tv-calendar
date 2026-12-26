<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Config;
use App\Controllers\SharedListController;
use App\Entity\Show;
use App\Entity\User;
use App\Enum\NotificationTime;
use App\Exception\NotFoundException;
use App\Services\SharedListService;
use App\Services\ShowService;
use App\Services\UserShowsService;
use DateTime;
use DI\Container;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\TestCase;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;
use Slim\Views\Twig;

final class SharedListPublicPageTest extends TestCase
{
    private Container $container;
    private EntityManager $entityManager;
    private SharedListService $sharedListService;
    private App $app;
    private int $tvMazeId = 7000;

    public function setUp(): void
    {
        exec('./bin/doctrine migrations:migrate --no-interaction', $_, $result);
        if ($result > 0) {
            $this->fail('running migrations failed' . PHP_EOL);
        }

        require_once __DIR__ . '/../../configs/path_constants.php';
        $this->container = require CONFIG_PATH . '/container/container.php';
        $this->entityManager = $this->container->get(EntityManager::class);
        $this->sharedListService = $this->container->get(SharedListService::class);
        $this->app = $this->container->get(App::class);
        $this->container->get(Twig::class)->getEnvironment()->setCache(false);
    }

    public function testGuestSeesTheOrderedListWithoutOwnerDetails(): void
    {
        [$user, $showA, $showB, $showC] = $this->seed();
        $list = $this->sharedListService->create(
            $user,
            'My December list',
            'Winter picks for friends',
            [$showB->getId(), $showA->getId(), $showC->getId()]
        );
        $this->setTimestamps($list->getId(), '2026-12-01 10:00:00', '2026-12-01 10:00:00');

        $response = $this->getPage('/l/' . $list->getToken());

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        $this->assertSame('no-referrer', $response->getHeaderLine('Referrer-Policy'));
        $this->assertStringContainsString('noindex, nofollow', $response->getHeaderLine('X-Robots-Tag'));

        $body = (string) $response->getBody();
        $this->assertStringContainsString('My December list', $body);
        $this->assertStringContainsString('Winter picks for friends', $body);
        $this->assertStringContainsString('3 shows', $body);
        $this->assertStringContainsString('Created', $body);
        $this->assertStringContainsString('Dec 1, 2026', $body);
        $this->assertStringNotContainsString('Updated', $body);
        $this->assertStringContainsString('noindex, nofollow', $body);
        $this->assertStringContainsString('Create a free account to import this list', $body);
        $this->assertStringNotContainsString('Follow these shows on ', $body);
        $this->assertStringNotContainsString('Edit list', $body);
        $this->assertStringNotContainsString('Add all to my shows', $body);
        $this->assertStringNotContainsString('owner-secret@example.com', $body);

        $this->assertStringContainsString(
            '/shows/' . $showB->getId() . '-' . $this->showService()->slugify($showB->getName()),
            $body
        );
        $positionB = strpos($body, $showB->getName());
        $positionA = strpos($body, $showA->getName());
        $positionC = strpos($body, $showC->getName());
        $this->assertNotFalse($positionB);
        $this->assertNotFalse($positionA);
        $this->assertNotFalse($positionC);
        $this->assertTrue($positionB < $positionA && $positionA < $positionC);
    }

    public function testReorderingShowsUpdatedInsteadOfCreated(): void
    {
        [$user, $showA, $showB, $showC] = $this->seed();
        $list = $this->sharedListService->create(
            $user,
            'My list',
            null,
            [$showA->getId(), $showB->getId(), $showC->getId()]
        );
        $this->setTimestamps($list->getId(), '2026-12-01 10:00:00', '2026-12-01 10:00:00');

        $this->entityManager->clear();
        $freshUser = $this->entityManager->find(User::class, $user->getId());
        $this->sharedListService->reorder($freshUser, $list->getId(), [
            $showC->getId(),
            $showB->getId(),
            $showA->getId(),
        ]);

        $response = $this->getPage('/l/' . $list->getToken());

        $this->assertSame(200, $response->getStatusCode());
        $body = (string) $response->getBody();
        $this->assertStringContainsString('Updated', $body);
        $this->assertStringNotContainsString('Created', $body);

        $positionC = strpos($body, $showC->getName());
        $positionB = strpos($body, $showB->getName());
        $positionA = strpos($body, $showA->getName());
        $this->assertNotFalse($positionC);
        $this->assertNotFalse($positionB);
        $this->assertNotFalse($positionA);
        $this->assertTrue($positionC < $positionB && $positionB < $positionA);
    }

    public function testOwnerSeesAnEditLinkInsteadOfTheSignupCta(): void
    {
        [$user, $showA] = $this->seed();
        $list = $this->sharedListService->create($user, 'Owner list', null, [$showA->getId()]);
        $token = $list->getToken();

        $this->entityManager->clear();
        $freshUser = $this->entityManager->find(User::class, $user->getId());
        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/l/' . $token)
            ->withAttribute('user', $freshUser);
        $response = $this->app->handle($request);

        $this->assertSame(200, $response->getStatusCode());
        $body = (string) $response->getBody();
        $this->assertStringContainsString('Edit list', $body);
        $this->assertStringContainsString('/lists/' . $token . '/edit', $body);
        $this->assertStringNotContainsString('Follow these shows on ', $body);
        $this->assertStringNotContainsString('Create a free account to import this list', $body);
        $this->assertStringNotContainsString('Add all to my shows', $body);
        $this->assertStringNotContainsString('owner-secret@example.com', $body);
    }

    public function testLoggedInViewerSeesFollowStateAndImportControls(): void
    {
        [$owner, $showA, $showB, $showC] = $this->seed();
        $list = $this->sharedListService->create(
            $owner,
            'Viewer list',
            null,
            [$showA->getId(), $showB->getId(), $showC->getId()]
        );
        $token = $list->getToken();
        $viewer = $this->createUser('viewer@example.com');

        $userShowsService = $this->container->get(UserShowsService::class);
        $userShowsService->add($showA, $viewer);

        $this->entityManager->clear();
        $freshViewer = $this->entityManager->find(User::class, $viewer->getId());
        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/l/' . $token)
            ->withAttribute('user', $freshViewer);
        $response = $this->app->handle($request);

        $this->assertSame(200, $response->getStatusCode());
        $body = (string) $response->getBody();
        $this->assertStringContainsString('Add all to my shows', $body);
        $this->assertStringContainsString('On your list', $body);
        $this->assertSame(2, substr_count($body, 'add-shared-show'));
        $this->assertStringNotContainsString('All shows are on your list', $body);
        $this->assertStringNotContainsString('Create a free account to import this list', $body);
        $this->assertStringNotContainsString('owner-secret@example.com', $body);

        $userShowsService->add($this->entityManager->find(Show::class, $showB->getId()), $freshViewer);
        $userShowsService->add($this->entityManager->find(Show::class, $showC->getId()), $freshViewer);
        $this->entityManager->clear();
        $freshViewer = $this->entityManager->find(User::class, $freshViewer->getId());
        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/l/' . $token)
            ->withAttribute('user', $freshViewer);
        $response = $this->app->handle($request);

        $body = (string) $response->getBody();
        $this->assertStringContainsString('All shows are on your list', $body);
        $this->assertStringNotContainsString('Add all to my shows', $body);
        $this->assertStringNotContainsString('add-shared-show', $body);
    }

    public function testImportMergesListIntoViewersFollowedShows(): void
    {
        [$owner, $showA, $showB, $showC] = $this->seed();
        $list = $this->sharedListService->create(
            $owner,
            'Import list',
            null,
            [$showA->getId(), $showB->getId(), $showC->getId()]
        );
        $viewer = $this->createUser('viewer@example.com');
        $userShowsService = $this->container->get(UserShowsService::class);
        $userShowsService->add($showA, $viewer);

        $controller = $this->container->get(SharedListController::class);
        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/l/' . $list->getToken() . '/import')
            ->withAttribute('user', $viewer);
        $response = $controller->import($request, new Response(), ['token' => $list->getToken()]);

        $this->assertSame(200, $response->getStatusCode());
        $json = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(2, $json['added']);
        $this->assertSame('2 shows added to your shows', $json['msg']);

        $followedIds = array_map(
            fn ($userShow) => $userShow->getShow()->getId(),
            $userShowsService->get($viewer)
        );
        sort($followedIds);
        $expected = [$showA->getId(), $showB->getId(), $showC->getId()];
        sort($expected);
        $this->assertSame($expected, $followedIds);

        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/l/' . $list->getToken() . '/import')
            ->withAttribute('user', $viewer);
        $response = $controller->import($request, new Response(), ['token' => $list->getToken()]);
        $json = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(0, $json['added']);
        $this->assertSame('All shows are on your list', $json['msg']);
    }

    public function testImportWithUnknownTokenIsNotFound(): void
    {
        $viewer = $this->createUser('viewer@example.com');
        $controller = $this->container->get(SharedListController::class);
        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/l/missing-token/import')
            ->withAttribute('user', $viewer);

        $this->expectException(NotFoundException::class);
        $controller->import($request, new Response(), ['token' => 'missing-token']);
    }

    public function testUnknownTokenReturnsNotFound(): void
    {
        $response = $this->getPage('/l/this-token-does-not-exist');

        $this->assertSame(404, $response->getStatusCode());
    }

    public function tearDown(): void
    {
        exec('./bin/doctrine orm:schema-tool:drop --full-database --force', $_, $result);
        if ($result > 0) {
            $this->fail('db teardown failed' . PHP_EOL);
        }
    }

    /**
     * @return array{User, Show, Show, Show}
     */
    private function seed(): array
    {
        $user = $this->createUser('owner-secret@example.com');

        $showA = $this->createShow('Alpha Show');
        $showB = $this->createShow('Beta Show');
        $showC = $this->createShow('Gamma Show');
        $this->entityManager->flush();

        return [$user, $showA, $showB, $showC];
    }

    private function createUser(string $email): User
    {
        $user = new User();
        $user->setEmail($email);
        $user->setPassword('12345678');
        $user->setStartOfWeekSunday(false);
        $user->setNotificationTime(NotificationTime::AIRTIME);
        $user->setVerifiedAt(new DateTime());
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
        $show->setImageMedium(null);
        $this->entityManager->persist($show);

        return $show;
    }

    private function setTimestamps(int $listId, string $createdAt, string $updatedAt): void
    {
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE shared_lists SET created_at = ?, updated_at = ? WHERE id = ?',
            [$createdAt, $updatedAt, $listId]
        );
        $this->entityManager->clear();
    }

    private function getPage(string $path): \Psr\Http\Message\ResponseInterface
    {
        return $this->app->handle(
            (new ServerRequestFactory())->createServerRequest('GET', $path)
        );
    }

    private function config(): Config
    {
        return $this->container->get(Config::class);
    }

    private function showService(): ShowService
    {
        return $this->container->get(ShowService::class);
    }
}
