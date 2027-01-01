<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config;
use App\Exception\NotFoundException;
use App\Services\IcsFeedService;
use App\Services\RateLimiter;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class IcsController
{
    public function __construct(
        private readonly IcsFeedService $icsFeedService,
        private readonly RateLimiter $rateLimiter,
        private readonly Config $config,
    ) {}

    public function feed(Request $request, Response $response, array $args): Response
    {
        $token = (string) ($args['token'] ?? '');
        $user = $this->icsFeedService->findUserByToken($token);

        if ($user === null) {
            throw new NotFoundException();
        }

        if (! $this->icsFeedService->canUse($user)) {
            return $this->plainResponse($response, 403, 'This calendar feed requires an active Pro plan.');
        }

        $limit = max(1, (int) $this->config->get('ics.rate_limit.limit', 120));
        $window = max(1, (int) $this->config->get('ics.rate_limit.window', 3600));
        $rateLimit = $this->rateLimiter->consume('ics:' . hash('sha256', $token), $limit, $window);

        if (! $rateLimit->allowed) {
            return $this->plainResponse(
                $response,
                429,
                'Too many calendar feed requests.',
                ['Retry-After' => (string) $rateLimit->retryAfter]
            );
        }

        $body = $this->icsFeedService->buildFeed($user);
        if ($body === null) {
            return $this->plainResponse($response, 403, 'This calendar feed requires an active Pro plan.');
        }

        $etag = '"' . hash('sha256', $body) . '"';
        $headers = [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="' . $this->downloadFilename() . '"',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
            'ETag' => $etag,
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
        ];

        if ($this->etagMatches($request->getHeaderLine('If-None-Match'), $etag)) {
            return $this->withHeaders($response->withStatus(304), $headers);
        }

        $response = $this->withHeaders($response->withStatus(200), $headers);
        $response->getBody()->write($body);

        return $response;
    }

    /**
     * @param array<string, string> $extraHeaders
     */
    private function plainResponse(
        Response $response,
        int $status,
        string $message,
        array $extraHeaders = []
    ): Response {
        $response = $this->withHeaders($response->withStatus($status), array_merge([
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
        ], $extraHeaders));

        $response->getBody()->write($message . "\n");

        return $response;
    }

    /**
     * @param array<string, string> $headers
     */
    private function withHeaders(Response $response, array $headers): Response
    {
        foreach ($headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }

    private function downloadFilename(): string
    {
        $appName = mb_strtolower(trim((string) $this->config->get('app_name', '')), 'UTF-8');
        $slug = preg_replace('/[^a-z0-9]+/', '-', $appName) ?? '';
        $slug = trim($slug, '-');

        return ($slug !== '' ? $slug : 'calendar') . '.ics';
    }

    private function etagMatches(string $ifNoneMatch, string $etag): bool
    {
        if (trim($ifNoneMatch) === '') {
            return false;
        }

        foreach (explode(',', $ifNoneMatch) as $candidate) {
            $candidate = trim($candidate);
            if ($candidate === '*') {
                return true;
            }
            if (preg_replace('/^W\//', '', $candidate) === $etag) {
                return true;
            }
        }

        return false;
    }
}
