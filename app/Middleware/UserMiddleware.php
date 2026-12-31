<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Contracts\AuthInterface;
use App\Services\EntitlementService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Views\Twig;

class UserMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly Twig $twig,
        private readonly AuthInterface $auth,
        private readonly EntitlementService $entitlementService
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($user = $this->auth->user()) {
            $this->twig->getEnvironment()->addGlobal(
                'user',
                [
                'id' => $user->getId(),
                'verifiedAt' => $user->getVerifiedAt(),
                'startOfWeekSunday' => $user->getStartOfWeekSunday(),
                'isPro' => $this->entitlementService->isPro($user),
                ]
            );
            return $handler->handle($request->withAttribute('user', $user));
        }

        return $handler->handle($request);
    }
}
