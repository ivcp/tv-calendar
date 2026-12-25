<?php

declare(strict_types=1);

namespace Tests\Unit\Middleware;

use App\Config;
use App\Entity\User;
use App\Middleware\VerifiedMiddleware;
use App\ResponseFormatter;
use App\Services\RequestService;
use DateTime;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;
use Tests\Unit\Support\InMemorySession;

final class VerifiedMiddlewareTest extends TestCase
{
    public function testItLetsVerifiedUsersThrough(): void
    {
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())->method('handle')->willReturn(new Response());

        $response = $this->middleware()->process(
            $this->request($this->user(true)),
            $handler
        );

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testItRedirectsUnverifiedPageRequestsToProfile(): void
    {
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');

        $response = $this->middleware()->process(
            $this->request($this->user(false)),
            $handler
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('/profile', $response->getHeaderLine('Location'));
    }

    public function testItReturnsForbiddenJsonForUnverifiedXhrRequests(): void
    {
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');

        $response = $this->middleware()->process(
            $this->request($this->user(false))->withHeader('X-Requested-With', 'XMLHttpRequest'),
            $handler
        );

        $this->assertSame(403, $response->getStatusCode());
        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('Please verify your email to share lists', $body['msg']);
    }

    public function testItHandlesRequestsWithoutAUser(): void
    {
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');

        $redirect = $this->middleware()->process($this->request(null), $handler);
        $this->assertSame(302, $redirect->getStatusCode());
        $this->assertSame('/login', $redirect->getHeaderLine('Location'));

        $xhr = $this->middleware()->process(
            $this->request(null)->withHeader('X-Requested-With', 'XMLHttpRequest'),
            $handler
        );
        $this->assertSame(403, $xhr->getStatusCode());
        $body = json_decode((string) $xhr->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('log in to perform action', $body['msg']);
    }

    private function middleware(): VerifiedMiddleware
    {
        return new VerifiedMiddleware(
            new ResponseFactory(),
            new RequestService(new InMemorySession()),
            new ResponseFormatter(new Config(['json_tags' => JSON_UNESCAPED_SLASHES]))
        );
    }

    private function user(bool $verified): User
    {
        $user = new User();
        $user->setEmail('user@example.com');
        $user->setVerifiedAt($verified ? new DateTime() : null);

        return $user;
    }

    private function request(?User $user): ServerRequestInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/lists');

        return $user ? $request->withAttribute('user', $user) : $request;
    }
}
