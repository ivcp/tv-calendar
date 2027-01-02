<?php

declare(strict_types=1);

namespace Tests\Unit\Controllers;

use App\Config;
use App\Controllers\ProfileController;
use App\Contracts\AuthInterface;
use App\Contracts\RequestValidatorInterface;
use App\Contracts\UserProviderServiceInterface;
use App\DataObjects\NotificationMessage;
use App\Entity\User;
use App\Enum\WeightLevel;
use App\Notifications\DiscordNotificationSender;
use App\Notifications\TelegramNotificationSender;
use App\RequestValidators\RequestValidatorFactory;
use App\ResponseFormatter;
use App\Services\CalendarPreferencesService;
use App\Services\IcsFeedService;
use App\Services\NtfyService;
use App\Services\RequestService;
use App\Services\UserSettingsService;
use DateTime;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;
use Slim\Views\Twig;
use Tests\Unit\Support\InMemorySession;

class ProfileControllerTest extends TestCase
{
    private UserSettingsService&MockObject $userSettingsService;
    private NtfyService&MockObject $ntfyService;
    private RequestValidatorFactory&MockObject $validatorFactory;
    private CalendarPreferencesService&MockObject $calendarPreferencesService;
    private IcsFeedService&MockObject $icsFeedService;
    private TelegramNotificationSender&MockObject $telegramNotificationSender;

    protected function setUp(): void
    {
        $this->userSettingsService = $this->createMock(UserSettingsService::class);
        $this->ntfyService = $this->createMock(NtfyService::class);
        $this->calendarPreferencesService = $this->createMock(CalendarPreferencesService::class);
        $this->icsFeedService = $this->createMock(IcsFeedService::class);
        $this->telegramNotificationSender = $this->createMock(TelegramNotificationSender::class);

        $validator = $this->createMock(RequestValidatorInterface::class);
        $validator->method('validate')->willReturnArgument(0);

        $this->validatorFactory = $this->createMock(RequestValidatorFactory::class);
        $this->validatorFactory->method('make')->willReturn($validator);
    }

    public function testUnverifiedUserCannotEnableNtfyNotifications(): void
    {
        $user = $this->user(verified: false);

        $this->userSettingsService->expects($this->never())->method('setupNtfyNotifications');
        $this->ntfyService->expects($this->never())->method('createUser');

        $response = $this->controller()->updateSettings(
            $this->request($user, [
                'notificationsPassword' => 'password123',
                'confirmNotificationsPassword' => 'password123',
            ]),
            new Response()
        );

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(
            'Please verify your email to use notifications',
            $this->json($response)['msg'] ?? null
        );
    }

    public function testUnverifiedUserCannotSendTestNtfyMessage(): void
    {
        $user = $this->user(verified: false);

        $this->ntfyService->expects($this->never())->method('sendNotification');

        $response = $this->controller()->sendTestNtfyMessage(
            $this->request($user),
            new Response()
        );

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(
            'Please verify your email to use notifications',
            $this->json($response)['msg'] ?? null
        );
    }

    public function testVerifiedUserCanEnableNtfyNotifications(): void
    {
        $user = $this->user(verified: true);

        $this->userSettingsService
            ->expects($this->once())
            ->method('setupNtfyNotifications')
            ->with($user, 'password123');

        $response = $this->controller()->updateSettings(
            $this->request($user, [
                'notificationsPassword' => 'password123',
                'confirmNotificationsPassword' => 'password123',
            ]),
            new Response()
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('settings saved', $this->json($response)['msg'] ?? null);
    }

    public function testVerifiedUserCanSendTestNtfyMessage(): void
    {
        $user = $this->user(verified: true);
        $user->setNtfyTopic('abc123');

        $this->ntfyService
            ->expects($this->once())
            ->method('sendNotification')
            ->with('abc123', 'Test', 'This is a test message');

        $response = $this->controller()->sendTestNtfyMessage(
            $this->request($user),
            new Response()
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('test notification sent', $this->json($response)['msg'] ?? null);
    }

    public function testVerifiedUserCanEnableTelegramNotifications(): void
    {
        $user = $this->user(verified: true);

        $this->userSettingsService
            ->expects($this->once())
            ->method('setupTelegramNotifications')
            ->with($user, '123456789');

        $response = $this->controller($this->telegramConfig())->updateSettings(
            $this->request($user, [
                'telegramChatId' => '123456789',
            ]),
            new Response()
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('settings saved', $this->json($response)['msg'] ?? null);
    }

    public function testTelegramNotificationsCannotBeEnabledWhenNotConfigured(): void
    {
        $user = $this->user(verified: true);

        $this->userSettingsService->expects($this->never())->method('setupTelegramNotifications');

        $response = $this->controller()->updateSettings(
            $this->request($user, ['telegramChatId' => '123456789']),
            new Response()
        );

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame(
            'Telegram notifications are not configured',
            $this->json($response)['errors'] ?? null
        );
    }

    public function testVerifiedUserCanSendTestTelegramMessage(): void
    {
        $user = $this->user(verified: true);
        $user->setTelegramChatId('123456789');

        $this->telegramNotificationSender
            ->expects($this->once())
            ->method('send')
            ->with($this->callback(
                fn (NotificationMessage $message): bool => $message->address === '123456789'
            ));

        $response = $this->controller($this->telegramConfig())->sendTestTelegramMessage(
            $this->request($user),
            new Response()
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('test notification sent', $this->json($response)['msg'] ?? null);
    }

    public function testFreeUserCannotChangeCalendarWeights(): void
    {
        $user = $this->user(verified: true);
        $this->calendarPreferencesService->method('canCustomize')->willReturn(false);
        $this->userSettingsService->expects($this->never())->method('setCalendarWeightLevels');

        $response = $this->controller()->updateSettings(
            $this->request($user, [
                'popularWeightLevel' => 'more',
                'premieresWeightLevel' => 'fewer',
            ]),
            new Response()
        );

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(
            'Calendar weights are a Pro feature',
            $this->json($response)['msg'] ?? null
        );
    }

    public function testProUserCanChangeCalendarWeights(): void
    {
        $user = $this->user(verified: true);
        $this->calendarPreferencesService->method('canCustomize')->willReturn(true);
        $this->userSettingsService
            ->expects($this->once())
            ->method('setCalendarWeightLevels')
            ->with($user, WeightLevel::More, WeightLevel::Fewer);

        $response = $this->controller()->updateSettings(
            $this->request($user, [
                'popularWeightLevel' => 'more',
                'premieresWeightLevel' => 'fewer',
            ]),
            new Response()
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('settings saved', $this->json($response)['msg'] ?? null);
    }

    public function testFreeUserCannotChangeCalendarGenres(): void
    {
        $user = $this->user(verified: true);
        $this->calendarPreferencesService->method('canCustomize')->willReturn(false);
        $this->userSettingsService->expects($this->never())->method('setPopularGenres');
        $this->userSettingsService->expects($this->never())->method('setPremieresGenres');

        $response = $this->controller()->updateSettings(
            $this->request($user, [
                'tab' => 'popular',
                'genres' => ['Drama'],
            ]),
            new Response()
        );

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(
            'Calendar filters are a Pro feature',
            $this->json($response)['msg'] ?? null
        );
    }

    public function testProUserCanChangePopularGenres(): void
    {
        $user = $this->user(verified: true);
        $this->calendarPreferencesService->method('canCustomize')->willReturn(true);
        $this->userSettingsService
            ->expects($this->once())
            ->method('setPopularGenres')
            ->with($user, ['Drama', 'Comedy']);

        $response = $this->controller()->updateSettings(
            $this->request($user, [
                'tab' => 'popular',
                'genres' => ['Drama', 'Comedy'],
            ]),
            new Response()
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('settings saved', $this->json($response)['msg'] ?? null);
    }

    public function testProUserCanChangePremieresGenres(): void
    {
        $user = $this->user(verified: true);
        $this->calendarPreferencesService->method('canCustomize')->willReturn(true);
        $this->userSettingsService
            ->expects($this->once())
            ->method('setPremieresGenres')
            ->with($user, ['Action']);

        $response = $this->controller()->updateSettings(
            $this->request($user, [
                'tab' => 'premieres',
                'genres' => ['Action'],
            ]),
            new Response()
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('settings saved', $this->json($response)['msg'] ?? null);
    }

    public function testFreeUserCannotChangeCalendarNetworks(): void
    {
        $user = $this->user(verified: true);
        $this->calendarPreferencesService->method('canCustomize')->willReturn(false);
        $this->userSettingsService->expects($this->never())->method('setPopularNetworks');
        $this->userSettingsService->expects($this->never())->method('setPremieresNetworks');

        $response = $this->controller()->updateSettings(
            $this->request($user, [
                'tab' => 'popular',
                'networks' => ['HBO'],
            ]),
            new Response()
        );

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(
            'Calendar filters are a Pro feature',
            $this->json($response)['msg'] ?? null
        );
    }

    public function testProUserCanChangePopularNetworks(): void
    {
        $user = $this->user(verified: true);
        $this->calendarPreferencesService->method('canCustomize')->willReturn(true);
        $this->userSettingsService
            ->expects($this->once())
            ->method('setPopularNetworks')
            ->with($user, ['HBO', 'Netflix']);

        $response = $this->controller()->updateSettings(
            $this->request($user, [
                'tab' => 'popular',
                'networks' => ['HBO', 'Netflix'],
            ]),
            new Response()
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('settings saved', $this->json($response)['msg'] ?? null);
    }

    public function testProUserCanChangePremieresNetworks(): void
    {
        $user = $this->user(verified: true);
        $this->calendarPreferencesService->method('canCustomize')->willReturn(true);
        $this->userSettingsService
            ->expects($this->once())
            ->method('setPremieresNetworks')
            ->with($user, ['Netflix']);

        $response = $this->controller()->updateSettings(
            $this->request($user, [
                'tab' => 'premieres',
                'networks' => ['Netflix'],
            ]),
            new Response()
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('settings saved', $this->json($response)['msg'] ?? null);
    }

    public function testFreeUserCannotChangeCalendarCountries(): void
    {
        $user = $this->user(verified: true);
        $this->calendarPreferencesService->method('canCustomize')->willReturn(false);
        $this->userSettingsService->expects($this->never())->method('setPopularCountries');
        $this->userSettingsService->expects($this->never())->method('setPremieresCountries');

        $response = $this->controller()->updateSettings(
            $this->request($user, [
                'tab' => 'popular',
                'countries' => ['United States'],
            ]),
            new Response()
        );

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(
            'Calendar filters are a Pro feature',
            $this->json($response)['msg'] ?? null
        );
    }

    public function testProUserCanChangePopularCountries(): void
    {
        $user = $this->user(verified: true);
        $this->calendarPreferencesService->method('canCustomize')->willReturn(true);
        $this->userSettingsService
            ->expects($this->once())
            ->method('setPopularCountries')
            ->with($user, ['United States', 'Japan']);

        $response = $this->controller()->updateSettings(
            $this->request($user, [
                'tab' => 'popular',
                'countries' => ['United States', 'Japan'],
            ]),
            new Response()
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('settings saved', $this->json($response)['msg'] ?? null);
    }

    public function testProUserCanChangePremieresCountries(): void
    {
        $user = $this->user(verified: true);
        $this->calendarPreferencesService->method('canCustomize')->willReturn(true);
        $this->userSettingsService
            ->expects($this->once())
            ->method('setPremieresCountries')
            ->with($user, ['Japan']);

        $response = $this->controller()->updateSettings(
            $this->request($user, [
                'tab' => 'premieres',
                'countries' => ['Japan'],
            ]),
            new Response()
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('settings saved', $this->json($response)['msg'] ?? null);
    }

    public function testUserCanToggleShowHoverDetails(): void
    {
        $user = $this->user(verified: true);
        $this->userSettingsService
            ->expects($this->once())
            ->method('setShowHoverDetails')
            ->with($user, true);

        $response = $this->controller()->updateSettings(
            $this->request($user, ['showHoverDetails' => true]),
            new Response()
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('settings saved', $this->json($response)['msg'] ?? null);
    }

    public function testFreeUserCannotCreateCalendarFeed(): void
    {
        $user = $this->user(verified: true);
        $this->icsFeedService->method('canUse')->willReturn(false);
        $this->icsFeedService->expects($this->never())->method('generateToken');

        $response = $this->controller()->updateSettings(
            $this->request($user, ['icsFeedAction' => 'generate']),
            new Response()
        );

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('Calendar feed is a Pro feature', $this->json($response)['msg'] ?? null);
    }

    public function testUnverifiedProUserCannotCreateCalendarFeed(): void
    {
        $user = $this->user(verified: false);
        $this->icsFeedService->method('canUse')->willReturn(true);
        $this->icsFeedService->expects($this->never())->method('generateToken');

        $response = $this->controller()->updateSettings(
            $this->request($user, ['icsFeedAction' => 'generate']),
            new Response()
        );

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(
            'Please verify your email to use the calendar feed',
            $this->json($response)['msg'] ?? null
        );
    }

    public function testProUserCanCreateCalendarFeed(): void
    {
        $user = $this->user(verified: true);
        $this->icsFeedService->method('canUse')->willReturn(true);
        $this->icsFeedService->expects($this->once())->method('generateToken')->with($user);

        $response = $this->controller()->updateSettings(
            $this->request($user, ['icsFeedAction' => 'generate']),
            new Response()
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('calendar feed created', $this->json($response)['msg'] ?? null);
    }

    public function testProUserCanResetCalendarFeedLink(): void
    {
        $user = $this->user(verified: true);
        $this->icsFeedService->method('canUse')->willReturn(true);
        $this->icsFeedService->expects($this->once())->method('resetToken')->with($user);

        $response = $this->controller()->updateSettings(
            $this->request($user, ['icsFeedAction' => 'regenerate']),
            new Response()
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('calendar feed link reset', $this->json($response)['msg'] ?? null);
    }

    public function testProUserCanDisableCalendarFeed(): void
    {
        $user = $this->user(verified: true);
        $this->icsFeedService->method('canUse')->willReturn(true);
        $this->icsFeedService->expects($this->once())->method('disable')->with($user);

        $response = $this->controller()->updateSettings(
            $this->request($user, ['icsFeedAction' => 'disable']),
            new Response()
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('calendar feed disabled', $this->json($response)['msg'] ?? null);
    }

    public function testFreeUserCannotToggleCalendarFeedFilter(): void
    {
        $user = $this->user(verified: true);
        $this->icsFeedService->method('canUse')->willReturn(false);
        $this->icsFeedService->expects($this->never())->method('setNotificationsOnly');

        $response = $this->controller()->updateSettings(
            $this->request($user, ['icsNotificationsOnly' => true]),
            new Response()
        );

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('Calendar feed is a Pro feature', $this->json($response)['msg'] ?? null);
    }

    public function testProUserCanToggleCalendarFeedFilter(): void
    {
        $user = $this->user(verified: true);
        $this->icsFeedService->method('canUse')->willReturn(true);
        $this->icsFeedService->expects($this->once())
            ->method('setNotificationsOnly')
            ->with($user, true);

        $response = $this->controller()->updateSettings(
            $this->request($user, ['icsNotificationsOnly' => true]),
            new Response()
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('settings saved', $this->json($response)['msg'] ?? null);
    }

    private function controller(?Config $config = null): ProfileController
    {
        return new ProfileController(
            $this->createMock(Twig::class),
            new ResponseFormatter(new Config(['json_tags' => JSON_UNESCAPED_SLASHES])),
            $this->createMock(UserProviderServiceInterface::class),
            $this->createMock(AuthInterface::class),
            $this->validatorFactory,
            $this->userSettingsService,
            new RequestService(new InMemorySession()),
            $this->ntfyService,
            $config ?? new Config(['app_url' => 'https://tv-calendar.test']),
            $this->createMock(DiscordNotificationSender::class),
            $this->telegramNotificationSender,
            $this->calendarPreferencesService,
            $this->icsFeedService,
        );
    }

    private function telegramConfig(): Config
    {
        return new Config([
            'app_url' => 'https://tv-calendar.test',
            'telegram' => ['bot_token' => 'test-token', 'bot_username' => 'test_bot'],
        ]);
    }

    private function user(bool $verified): User
    {
        $user = new User();
        $user->setEmail('user@example.com');
        $user->setVerifiedAt($verified ? new DateTime() : null);

        return $user;
    }

    private function request(User $user, array $body = []): ServerRequestInterface
    {
        return (new ServerRequestFactory())
            ->createServerRequest('PATCH', '/profile')
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->withParsedBody($body)
            ->withAttribute('user', $user);
    }

    private function json(Response $response): array
    {
        return json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }
}
