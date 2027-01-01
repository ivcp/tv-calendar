<?php

declare(strict_types=1);

namespace Tests\Unit\Controllers;

use App\Config;
use App\Controllers\IcsController;
use App\DataObjects\RateLimitResult;
use App\Entity\User;
use App\Exception\NotFoundException;
use App\Services\IcsFeedService;
use App\Services\RateLimiter;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

final class IcsControllerTest extends TestCase
{
    private IcsFeedService&MockObject $icsFeedService;
    private RateLimiter&MockObject $rateLimiter;

    protected function setUp(): void
    {
        $this->icsFeedService = $this->createMock(IcsFeedService::class);
        $this->rateLimiter = $this->createMock(RateLimiter::class);
    }

    public function testUnknownTokenReturnsNotFound(): void
    {
        $this->icsFeedService->method('findUserByToken')->with('missing')->willReturn(null);

        $this->expectException(NotFoundException::class);

        $this->controller()->feed($this->request('missing'), new Response(), ['token' => 'missing']);
    }

    public function testLapsedUserGetsPlain403(): void
    {
        $user = $this->user();
        $this->icsFeedService->method('findUserByToken')->with('token')->willReturn($user);
        $this->icsFeedService->method('canUse')->with($user)->willReturn(false);
        $this->rateLimiter->expects($this->never())->method('consume');
        $this->icsFeedService->expects($this->never())->method('buildFeed');

        $response = $this->controller()->feed($this->request('token'), new Response(), ['token' => 'token']);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('text/plain; charset=utf-8', $response->getHeaderLine('Content-Type'));
        $this->assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        $this->assertStringContainsString('requires an active Pro plan', (string) $response->getBody());
    }

    public function testRateLimitedUserGets429WithRetryAfter(): void
    {
        $user = $this->user();
        $this->icsFeedService->method('findUserByToken')->willReturn($user);
        $this->icsFeedService->method('canUse')->willReturn(true);
        $this->rateLimiter->expects($this->once())
            ->method('consume')
            ->willReturn(new RateLimitResult(false, 121, 90));
        $this->icsFeedService->expects($this->never())->method('buildFeed');

        $response = $this->controller()->feed($this->request('token'), new Response(), ['token' => 'token']);

        $this->assertSame(429, $response->getStatusCode());
        $this->assertSame('90', $response->getHeaderLine('Retry-After'));
        $this->assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }

    public function testReturnsCalendarWithHeadersAndEtag(): void
    {
        $body = "BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n";
        $user = $this->user();
        $this->icsFeedService->method('findUserByToken')->willReturn($user);
        $this->icsFeedService->method('canUse')->willReturn(true);
        $this->rateLimiter->method('consume')->willReturn(new RateLimitResult(true, 1, 3600));
        $this->icsFeedService->expects($this->once())->method('buildFeed')->with($user)->willReturn($body);

        $response = $this->controller()->feed($this->request('token'), new Response(), ['token' => 'token']);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('text/calendar; charset=utf-8', $response->getHeaderLine('Content-Type'));
        $this->assertSame(
            'inline; filename="tv-show-calendar.ics"',
            $response->getHeaderLine('Content-Disposition')
        );
        $this->assertSame('private, max-age=0, must-revalidate', $response->getHeaderLine('Cache-Control'));
        $this->assertSame('noindex, nofollow', $response->getHeaderLine('X-Robots-Tag'));
        $this->assertSame('no-referrer', $response->getHeaderLine('Referrer-Policy'));
        $this->assertSame('"' . hash('sha256', $body) . '"', $response->getHeaderLine('ETag'));
        $this->assertSame($body, (string) $response->getBody());
    }

    public function testMatchingEtagReturns304(): void
    {
        $body = "BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n";
        $etag = '"' . hash('sha256', $body) . '"';
        $user = $this->user();
        $this->icsFeedService->method('findUserByToken')->willReturn($user);
        $this->icsFeedService->method('canUse')->willReturn(true);
        $this->rateLimiter->method('consume')->willReturn(new RateLimitResult(true, 1, 3600));
        $this->icsFeedService->method('buildFeed')->willReturn($body);

        $response = $this->controller()->feed(
            $this->request('token')->withHeader('If-None-Match', $etag),
            new Response(),
            ['token' => 'token']
        );

        $this->assertSame(304, $response->getStatusCode());
        $this->assertSame($etag, $response->getHeaderLine('ETag'));
        $this->assertSame('', (string) $response->getBody());

        $weakResponse = $this->controller()->feed(
            $this->request('token')->withHeader('If-None-Match', '"other", W/' . $etag),
            new Response(),
            ['token' => 'token']
        );
        $this->assertSame(304, $weakResponse->getStatusCode());
    }

    public function testNonMatchingEtagReturns200(): void
    {
        $body = "BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n";
        $user = $this->user();
        $this->icsFeedService->method('findUserByToken')->willReturn($user);
        $this->icsFeedService->method('canUse')->willReturn(true);
        $this->rateLimiter->method('consume')->willReturn(new RateLimitResult(true, 1, 3600));
        $this->icsFeedService->method('buildFeed')->willReturn($body);

        $response = $this->controller()->feed(
            $this->request('token')->withHeader('If-None-Match', '"stale"'),
            new Response(),
            ['token' => 'token']
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame($body, (string) $response->getBody());
    }

    public function testReturns403IfEntitlementIsLostDuringBuild(): void
    {
        $user = $this->user();
        $this->icsFeedService->method('findUserByToken')->willReturn($user);
        $this->icsFeedService->method('canUse')->willReturn(true);
        $this->rateLimiter->method('consume')->willReturn(new RateLimitResult(true, 1, 3600));
        $this->icsFeedService->method('buildFeed')->willReturn(null);

        $response = $this->controller()->feed($this->request('token'), new Response(), ['token' => 'token']);

        $this->assertSame(403, $response->getStatusCode());
    }

    private function controller(): IcsController
    {
        return new IcsController(
            $this->icsFeedService,
            $this->rateLimiter,
            new Config([
                'app_name' => 'TV Show Calendar',
                'ics' => [
                    'rate_limit' => [
                        'limit' => 120,
                        'window' => 3600,
                    ],
                ],
            ])
        );
    }

    private function request(string $token): \Psr\Http\Message\ServerRequestInterface
    {
        return (new ServerRequestFactory())->createServerRequest('GET', '/ics/' . $token . '.ics');
    }

    private function user(): User
    {
        $user = new User();
        $user->setEmail('pro@example.com');

        return $user;
    }
}
