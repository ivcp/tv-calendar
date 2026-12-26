<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Entity\Show;
use DateTime;
use DI\Container;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\TestCase;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;

final class ShowSearchTest extends TestCase
{
    private Container $container;
    private EntityManager $entityManager;
    private App $app;

    public function setUp(): void
    {
        exec('./bin/doctrine migrations:migrate --no-interaction', $_, $result);
        if ($result > 0) {
            $this->fail('running migrations failed' . PHP_EOL);
        }

        require_once __DIR__ . '/../../configs/path_constants.php';
        $this->container = require CONFIG_PATH . '/container/container.php';
        $this->entityManager = $this->container->get(EntityManager::class);
        $this->app = $this->container->get(App::class);
    }

    public function testSearchResultsIncludeThePosterImage(): void
    {
        $show = new Show();
        $show->setTvMazeId(8001);
        $show->setName('Alpha Show');
        $show->setGenres(['Drama']);
        $show->setStatus('running');
        $show->setWeight(100);
        $show->setImageMedium('https://example.com/alpha-medium.jpg');
        $show->setCreatedAt(new DateTime());
        $show->setUpdatedAt(new DateTime());
        $this->entityManager->persist($show);
        $this->entityManager->flush();

        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/search?query=alpha')
            ->withHeader('X-Requested-With', 'XMLHttpRequest');
        $response = $this->app->handle($request);

        $this->assertSame(200, $response->getStatusCode());
        $json = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertCount(1, $json['result']);
        $this->assertSame('Alpha Show', $json['result'][0]['name']);
        $this->assertSame('https://example.com/alpha-medium.jpg', $json['result'][0]['imageMedium']);
    }

    public function tearDown(): void
    {
        exec('./bin/doctrine orm:schema-tool:drop --full-database --force', $_, $result);
        if ($result > 0) {
            $this->fail('db teardown failed' . PHP_EOL);
        }
    }
}
