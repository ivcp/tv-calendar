<?php

declare(strict_types=1);

namespace App\Middleware;

use App\ResponseFormatter;
use App\Services\RequestService;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

class VerifiedMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly RequestService $requestService,
        private readonly ResponseFormatter $responseFormatter,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $user = $request->getAttribute('user');

        if (! $user) {
            if ($this->requestService->isXhr($request)) {
                return $this->responseFormatter->asJSONMessage(
                    $this->responseFactory->createResponse(),
                    403,
                    'log in to perform action'
                );
            }

            return $this->responseFactory->createResponse(302)->withHeader('Location', '/login');
        }

        if ($user->getVerifiedAt() !== null) {
            return $handler->handle($request);
        }

        if ($this->requestService->isXhr($request)) {
            return $this->responseFormatter->asJSONMessage(
                $this->responseFactory->createResponse(),
                403,
                'Please verify your email to share lists'
            );
        }

        return $this->responseFactory->createResponse(302)->withHeader('Location', '/profile');
    }
}
