<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Config;
use App\Entity\Show;
use App\Entity\User;
use App\Enum\NotificationTime;
use App\Services\SharedListService;
use App\Services\ShowService;
use DateTime;
use DI\Container;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\TestCase;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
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
        $this->assertStringContainsString($this->config()->get('app_name'), $body);
        $this->assertStringContainsString('Follow these shows on ', $body);
        $this->assertStringNotContainsString('Edit list', $body);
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
        $listId = $list->getId();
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
        $this->assertStringContainsString('/lists/' . $listId . '/edit', $body);
        $this->assertStringNotContainsString('Follow these shows on ', $body);
        $this->assertStringNotContainsString('owner-secret@example.com', $body);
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
        $user = new User();
        $user->setEmail('owner-secret@example.com');
        $user->setPassword('12345678');
        $user->setStartOfWeekSunday(false);
        $user->setNotificationTime(NotificationTime::AIRTIME);
        $user->setVerifiedAt(new DateTime());
        $this->entityManager->persist($user);

        $showA = $this->createShow('Alpha Show');
        $showB = $this->createShow('Beta Show');
        $showC = $this->createShow('Gamma Show');
        $this->entityManager->flush();

        return [$user, $showA, $showB, $showC];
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
