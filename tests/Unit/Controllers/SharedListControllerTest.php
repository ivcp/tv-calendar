<?php

declare(strict_types=1);

namespace Tests\Unit\Controllers;

use App\Config;
use App\Controllers\SharedListController;
use App\Contracts\RequestValidatorInterface;
use App\Entity\SharedList;
use App\Entity\User;
use App\RequestValidators\RequestValidatorFactory;
use App\ResponseFormatter;
use App\Services\EntitlementService;
use App\Services\RequestService;
use App\Services\SharedListService;
use App\Services\ShowService;
use App\Services\UserShowsService;
use DateTime;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;
use Slim\Views\Twig;
use Tests\Unit\Support\InMemorySession;

final class SharedListControllerTest extends TestCase
{
    private SharedListService $sharedListService;
    private RequestValidatorFactory $validatorFactory;

    protected function setUp(): void
    {
        $this->sharedListService = $this->createMock(SharedListService::class);

        $validator = $this->createMock(RequestValidatorInterface::class);
        $validator->method('validate')->willReturnArgument(0);

        $this->validatorFactory = $this->createMock(RequestValidatorFactory::class);
        $this->validatorFactory->method('make')->willReturn($validator);
    }

    public function testStoreCreatesTheListAndRedirectsToEdit(): void
    {
        $user = $this->user();
        $list = $this->listMock(7);

        $this->sharedListService
            ->expects($this->once())
            ->method('create')
            ->with($user, 'December', 'A note', ['2', '1'])
            ->willReturn($list);

        $response = $this->controller()->store(
            $this->request($user, ['title' => 'December', 'description' => 'A note', 'shows' => ['2', '1']]),
            new Response()
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('/lists/token7/edit?created=1', $response->getHeaderLine('Location'));
    }

    public function testUpdateReturnsJsonForXhrAndRedirectsOtherwise(): void
    {
        $user = $this->user();
        $list = $this->listMock(7);

        $this->sharedListService
            ->expects($this->exactly(2))
            ->method('getOwnedByToken')
            ->with($user, 'token7')
            ->willReturn($list);

        $this->sharedListService
            ->expects($this->exactly(2))
            ->method('updateDetails')
            ->with($user, 7, 'New title', null)
            ->willReturn($list);

        $xhrResponse = $this->controller()->update(
            $this->request($user, ['title' => 'New title'], '/lists/token7')->withHeader('X-Requested-With', 'XMLHttpRequest'),
            new Response(),
            ['token' => 'token7']
        );
        $this->assertSame(200, $xhrResponse->getStatusCode());
        $this->assertSame('list saved', $this->json($xhrResponse)['msg'] ?? null);

        $pageResponse = $this->controller()->update(
            $this->request($user, ['title' => 'New title'], '/lists/token7'),
            new Response(),
            ['token' => 'token7']
        );
        $this->assertSame(302, $pageResponse->getStatusCode());
        $this->assertSame('/lists/token7/edit?saved=1', $pageResponse->getHeaderLine('Location'));
    }

    public function testReorderAddAndRemoveDelegateToTheService(): void
    {
        $user = $this->user();
        $list = $this->listMock(7);

        $this->sharedListService
            ->expects($this->exactly(3))
            ->method('getOwnedByToken')
            ->with($user, 'token7')
            ->willReturn($list);

        $this->sharedListService
            ->expects($this->once())
            ->method('reorder')
            ->with($user, 7, ['3', '1', '2']);

        $this->sharedListService
            ->expects($this->once())
            ->method('addShow')
            ->with($user, 7, 12);

        $this->sharedListService
            ->expects($this->once())
            ->method('removeShow')
            ->with($user, 7, 12);

        $reorder = $this->controller()->reorder(
            $this->request($user, ['shows' => ['3', '1', '2']], '/lists/token7/order'),
            new Response(),
            ['token' => 'token7']
        );
        $this->assertSame(200, $reorder->getStatusCode());

        $add = $this->controller()->addShow(
            $this->request($user, ['showId' => 12], '/lists/token7/shows'),
            new Response(),
            ['token' => 'token7']
        );
        $this->assertSame(200, $add->getStatusCode());

        $remove = $this->controller()->removeShow(
            $this->request($user, [], '/lists/token7/shows/12'),
            new Response(),
            ['token' => 'token7', 'showId' => '12']
        );
        $this->assertSame(200, $remove->getStatusCode());
    }

    public function testDeleteReturnsJsonForXhrAndRedirectsOtherwise(): void
    {
        $user = $this->user();
        $list = $this->listMock(7);

        $this->sharedListService
            ->expects($this->exactly(2))
            ->method('getOwnedByToken')
            ->with($user, 'token7')
            ->willReturn($list);

        $this->sharedListService
            ->expects($this->exactly(2))
            ->method('delete')
            ->with($user, 7);

        $xhr = $this->controller()->delete(
            $this->request($user, [], '/lists/token7')->withHeader('X-Requested-With', 'XMLHttpRequest'),
            new Response(),
            ['token' => 'token7']
        );
        $this->assertSame(200, $xhr->getStatusCode());
        $this->assertSame('list deleted', $this->json($xhr)['msg'] ?? null);

        $page = $this->controller()->delete(
            $this->request($user, [], '/lists/token7'),
            new Response(),
            ['token' => 'token7']
        );
        $this->assertSame(302, $page->getStatusCode());
        $this->assertSame('/lists', $page->getHeaderLine('Location'));
    }

    private function controller(): SharedListController
    {
        return new SharedListController(
            $this->createMock(Twig::class),
            $this->validatorFactory,
            $this->sharedListService,
            $this->createMock(UserShowsService::class),
            $this->createMock(ShowService::class),
            new RequestService(new InMemorySession()),
            new ResponseFormatter(new Config(['json_tags' => JSON_UNESCAPED_SLASHES])),
            $this->createMock(EntitlementService::class)
        );
    }

    private function listMock(int $id): SharedList
    {
        $list = $this->createMock(SharedList::class);
        $list->method('getId')->willReturn($id);
        $list->method('getToken')->willReturn('token' . $id);

        return $list;
    }

    private function user(): User
    {
        $user = new User();
        $user->setEmail('user@example.com');
        $user->setVerifiedAt(new DateTime());

        return $user;
    }

    private function request(User $user, array $body, string $uri = '/lists'): ServerRequestInterface
    {
        return (new ServerRequestFactory())
            ->createServerRequest('POST', $uri)
            ->withParsedBody($body)
            ->withAttribute('user', $user);
    }

    private function json(Response $response): array
    {
        return json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }
}
