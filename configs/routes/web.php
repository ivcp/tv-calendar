<?php

declare(strict_types=1);

use App\Controllers\AboutController;
use App\Controllers\AuthController;
use App\Controllers\CalendarController;
use App\Controllers\IcsController;
use App\Controllers\PasswordResetController;
use App\Controllers\ProfileController;
use App\Controllers\SharedListController;
use App\Controllers\ShowController;
use App\Controllers\SitemapController;
use App\Mail\VerificationLinkService;
use App\Middleware\AuthMiddleware;
use App\Middleware\GuestMiddleware;
use App\Middleware\ValidateSignatureMiddleware;
use App\Middleware\VerifiedMiddleware;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

return function (App $app) {
    $app->get('/', [CalendarController::class, 'index']);
    $app->get(
        '/{year:\b19[2-9]\d|20[0-4]\d|2050\b}-{month:\b0[1-9]|1[0-2]\b}',
        [CalendarController::class, 'getMonth']
    );

    $app->get('/discover', [ShowController::class, 'discover']);
    $app->get('/networks', [CalendarController::class, 'networks']);
    $app->get('/countries', [CalendarController::class, 'countries']);

    $app->get('/shows/{showId:[0-9]+}[-{slug}]', [ShowController::class, 'get']);

    $app->get('/search', [ShowController::class, 'search']);
    $app->get('/sitemap.xml', [SitemapController::class, 'generate']);
    $app->get('/ics/{token:[A-Za-z0-9_-]+}.ics', [IcsController::class, 'feed']);

    $app->get('/l/{token:[A-Za-z0-9_-]+}', [SharedListController::class, 'show']);
    $app->post('/l/{token:[A-Za-z0-9_-]+}/import', [SharedListController::class, 'import'])
        ->add(AuthMiddleware::class);

    $app->get('/showlist', [ShowController::class, 'index']);
    $app->group('/showlist', function (RouteCollectorProxy $showlist) {
        $showlist->post('', [ShowController::class, 'store']);
        $showlist->patch('/{showId}', [ShowController::class, 'update']);
        $showlist->delete('/{showId}', [ShowController::class, 'delete']);
    })->add(AuthMiddleware::class);

    $app->group('/lists', function (RouteCollectorProxy $lists) {
        $lists->get('', [SharedListController::class, 'index']);
        $lists->get('/create', [SharedListController::class, 'createView']);
        $lists->post('', [SharedListController::class, 'store']);
        $lists->get('/{token:[A-Za-z0-9_-]+}/edit', [SharedListController::class, 'editView']);
        $lists->patch('/{token:[A-Za-z0-9_-]+}', [SharedListController::class, 'update']);
        $lists->patch('/{token:[A-Za-z0-9_-]+}/order', [SharedListController::class, 'reorder']);
        $lists->post('/{token:[A-Za-z0-9_-]+}/shows', [SharedListController::class, 'addShow']);
        $lists->delete('/{token:[A-Za-z0-9_-]+}/shows/{showId:[0-9]+}', [SharedListController::class, 'removeShow']);
        $lists->delete('/{token:[A-Za-z0-9_-]+}', [SharedListController::class, 'delete']);
    })->add(VerifiedMiddleware::class)->add(AuthMiddleware::class);

    $app->group('', function (RouteCollectorProxy $guest) {
        $guest->get('/login', [AuthController::class, 'loginView']);
        $guest->get('/register', [AuthController::class, 'registerView']);
        $guest->post('/login', [AuthController::class, 'login']);
        $guest->post('/register', [AuthController::class, 'register']);
    })->add(GuestMiddleware::class);

    // Reachable without a session: verification links are opened from email
    // clients on devices that may never have logged in.
    $app->get(VerificationLinkService::ROUTE_PATTERN, [AuthController::class, 'verify'])
        ->setName('verify')
        ->add(ValidateSignatureMiddleware::class);

    $app->group('', function (RouteCollectorProxy $user) {
        $user->post('/verify', [AuthController::class, 'resendEmail']);

        $user->post('/logout', [AuthController::class, 'logout']);
        $user->post('/logout-everywhere', [AuthController::class, 'logoutEverywhere']);
        $user->get('/update-password', [PasswordResetController::class, 'updatePasswordView']);
        $user->post('/update-password', [PasswordResetController::class, 'updatePassword']);
        $user->get('/profile', [ProfileController::class, 'index']);
        $user->patch('/profile', [ProfileController::class, 'updateSettings']);
        $user->delete('/profile', [ProfileController::class, 'delete']);
        $user->post('/ntfy-test', [ProfileController::class, 'sendTestNtfyMessage']);
        $user->post('/discord-test', [ProfileController::class, 'sendTestDiscordMessage']);
        $user->post('/telegram-test', [ProfileController::class, 'sendTestTelegramMessage']);
    })->add(AuthMiddleware::class);

    $app->get('/forgot-password', [PasswordResetController::class, 'forgotPasswordView']);
    $app->post('/forgot-password', [PasswordResetController::class, 'handleForgotPassword']);
    $app->get('/reset-password/{token}', [PasswordResetController::class, 'resetPasswordView'])
        ->setName('password-reset')
        ->add(ValidateSignatureMiddleware::class);
    $app->post('/reset-password/{token}', [PasswordResetController::class, 'resetPassword']);


    $app->get('/google-oauth', [AuthController::class, 'googleOauth']);

    $app->get('/about', [AboutController::class, 'about']);
    $app->get('/privacy-policy', [AboutController::class, 'privacy']);
    $app->get('/terms', [AboutController::class, 'terms']);
    $app->get('/contact', [AboutController::class, 'contact']);
    $app->get('/get-notified', [AboutController::class, 'notifications']);
    $app->get('/watch-while-traveling', [AboutController::class, 'vpnAffiliatePage']);
};
