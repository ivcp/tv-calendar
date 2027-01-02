<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config;
use App\Exception\NotificationFailedException;
use App\Contracts\AuthInterface;
use App\Contracts\UserProviderServiceInterface;
use App\DataObjects\NotificationMessage;
use App\Enum\NotificationTime;
use App\Enum\WeightLevel;
use App\Notifications\DiscordNotificationSender;
use App\Notifications\TelegramNotificationSender;
use App\RequestValidators\EnableDiscordNotificationsRequestValidator;
use App\RequestValidators\EnableNtfyNotificationsRequestValidator;
use App\RequestValidators\EnableTelegramNotificationsRequestValidator;
use App\RequestValidators\RequestValidatorFactory;
use App\RequestValidators\SetCalendarCountriesRequestValidator;
use App\RequestValidators\SetCalendarGenresRequestValidator;
use App\RequestValidators\SetCalendarNetworksRequestValidator;
use App\RequestValidators\IcsFeedActionRequestValidator;
use App\RequestValidators\SetCalendarWeightLevelsRequestValidator;
use App\RequestValidators\SetIcsNotificationsOnlyRequestValidator;
use App\RequestValidators\SetNotificationTimeRequestValidator;
use App\RequestValidators\SetShowHoverDetailsRequestValidator;
use App\RequestValidators\StartOfWeekRequestValidator;
use App\ResponseFormatter;
use App\Services\CalendarPreferencesService;
use App\Services\IcsFeedService;
use App\Services\NtfyService;
use App\Services\RequestService;
use App\Services\UrlProtectionService;
use App\Services\UserSettingsService;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use Slim\Views\Twig;

class ProfileController
{
    public function __construct(
        private readonly Twig $twig,
        private readonly ResponseFormatter $responseFormatter,
        private readonly UserProviderServiceInterface $userProviderService,
        private readonly AuthInterface $auth,
        private readonly RequestValidatorFactory $requestValidatorFactory,
        private readonly UserSettingsService $userSettingsService,
        private readonly RequestService $requestService,
        private readonly NtfyService $ntfyService,
        private readonly Config $config,
        private readonly DiscordNotificationSender $discordNotification,
        private readonly TelegramNotificationSender $telegramNotification,
        private readonly CalendarPreferencesService $calendarPreferencesService,
        private readonly IcsFeedService $icsFeedService,
    ) {}
    public function index(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        $discordWebhookUrl = null;
        if ($discordUrlEncrypted = $user->getDiscordWebhookUrl()) {
            $urlProtectionService = new UrlProtectionService($this->config->get('url_secret_key'));
            $discordWebhookUrl = $urlProtectionService->decrypt($discordUrlEncrypted);
        }

        $canCustomizeCalendar = $this->calendarPreferencesService->canCustomize($user);

        return $this->twig->render(
            $response,
            'profile/index.twig',
            [
                'email' => $user->getEmail(),
                'verified' => $user->getVerifiedAt(),
                'passwordSet' => $user->getPassword() !== null,
                'ntfyTopic' => $user->getNtfyTopic(),
                'discordWebhookUrl' => $discordWebhookUrl,
                'telegramChatId' => $user->getTelegramChatId(),
                'telegramAvailable' => $this->isTelegramConfigured(),
                'telegramBotUsername' => $this->config->get('telegram.bot_username', ''),
                'startOfWeekSunday' => $user->getStartOfWeekSunday(),
                'showHoverDetails' => $user->getShowHoverDetails(),
                'notificationTime' => $user->getNotificationTime()->value,
                'canCustomizeCalendar' => $canCustomizeCalendar,
                'popularWeightLevel' => $this->calendarPreferencesService->popularLevelFor($user)->value,
                'premieresWeightLevel' => $this->calendarPreferencesService->premieresLevelFor($user)->value,
                'popularGenres' => $this->calendarPreferencesService->popularGenresFor($user),
                'premieresGenres' => $this->calendarPreferencesService->premieresGenresFor($user),
                'popularNetworks' => $this->calendarPreferencesService->popularNetworksFor($user),
                'premieresNetworks' => $this->calendarPreferencesService->premieresNetworksFor($user),
                'popularCountries' => $this->calendarPreferencesService->popularCountriesFor($user),
                'premieresCountries' => $this->calendarPreferencesService->premieresCountriesFor($user),
                'noCountryValue' => CalendarPreferencesService::NO_COUNTRY,
                'hasSavedCalendarPreferences' => ! $canCustomizeCalendar
                    && $this->calendarPreferencesService->hasStoredPreferences($user),
                'canUseIcsFeed' => $this->icsFeedService->canUse($user),
                'icsFeedUrl' => $this->icsFeedService->getFeedUrl($user),
                'icsNotificationsOnly' => $user->getIcsNotificationsOnly(),
                'hasSavedIcsFeed' => $user->getIcsToken() !== null,
                'icsPastDays' => $this->icsFeedService->pastDays(),
                'icsFutureDays' => $this->icsFeedService->futureDays(),
            ]
        );
    }
    public function delete(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        $this->userProviderService->deleteUser($user);
        $this->auth->logout();
        return $this->responseFormatter->asJSONMessage($response, 200, 'profile deleted');
    }

    public function updateSettings(Request $request, Response $response): Response
    {
        if (!$this->requestService->isXhr($request)) {
            return $this->responseFormatter->asJSONErrors($response->withStatus(400), 'bad request');
        }
        $body =  $request->getParsedBody();

        if (array_key_exists('startOfWeekSunday', $body)) {
            return $this->setStartOfWeek($request, $response);
        };

        if (array_key_exists('showHoverDetails', $body)) {
            return $this->setShowHoverDetails($request, $response);
        }

        if (array_key_exists('notificationsPassword', $body)) {
            return $this->enableNtfyNotifications($request, $response);
        };

        if (array_key_exists('discordWebhookUrl', $body)) {
            return $this->enableDiscordNotifications($request, $response);
        };

        if (array_key_exists('telegramChatId', $body)) {
            return $this->enableTelegramNotifications($request, $response);
        };

        if (array_key_exists('disableNtfyNotifications', $body)) {
            return $this->disableNtfyNotifications($request, $response);
        };
        if (array_key_exists('disableDiscordNotifications', $body)) {
            return $this->disableDiscordNotifications($request, $response);
        };
        if (array_key_exists('disableTelegramNotifications', $body)) {
            return $this->disableTelegramNotifications($request, $response);
        };

        if (array_key_exists('notificationTime', $body)) {
            return $this->setNotificationTime($request, $response);
        };

        if (array_key_exists('popularWeightLevel', $body) || array_key_exists('premieresWeightLevel', $body)) {
            return $this->setCalendarWeightLevels($request, $response);
        }

        if (array_key_exists('tab', $body) && array_key_exists('genres', $body)) {
            return $this->setCalendarGenres($request, $response);
        }

        if (array_key_exists('tab', $body) && array_key_exists('networks', $body)) {
            return $this->setCalendarNetworks($request, $response);
        }

        if (array_key_exists('tab', $body) && array_key_exists('countries', $body)) {
            return $this->setCalendarCountries($request, $response);
        }

        if (array_key_exists('icsFeedAction', $body)) {
            return $this->handleIcsFeedAction($request, $response);
        }

        if (array_key_exists('icsNotificationsOnly', $body)) {
            return $this->setIcsNotificationsOnly($request, $response);
        }

        return $this->responseFormatter->asJSONErrors($response->withStatus(400), 'bad request');
    }

    private function setStartOfWeek(Request $request, Response $response): Response
    {
        $data = $this->requestValidatorFactory->make(StartOfWeekRequestValidator::class)->validate(
            $request->getParsedBody()
        );
        $user = $request->getAttribute('user');
        $this->userSettingsService->setStartOfWeek($user, $data['startOfWeekSunday']);

        return $this->responseFormatter->asJSONMessage($response, 200, 'settings saved');
    }

    private function setShowHoverDetails(Request $request, Response $response): Response
    {
        $data = $this->requestValidatorFactory->make(SetShowHoverDetailsRequestValidator::class)->validate(
            $request->getParsedBody()
        );
        $user = $request->getAttribute('user');
        $this->userSettingsService->setShowHoverDetails($user, $data['showHoverDetails']);

        return $this->responseFormatter->asJSONMessage($response, 200, 'settings saved');
    }

    private function enableNtfyNotifications(Request $request, Response $response): Response
    {
        if (! $this->isVerified($request)) {
            return $this->unverifiedAccountResponse($response);
        }

        $data = $this->requestValidatorFactory->make(EnableNtfyNotificationsRequestValidator::class)->validate(
            $request->getParsedBody()
        );

        $user = $request->getAttribute('user');
        $this->userSettingsService->setupNtfyNotifications($user, $data['notificationsPassword']);

        return $this->responseFormatter->asJSONMessage($response, 200, 'settings saved');
    }

    private function enableDiscordNotifications(Request $request, Response $response): Response
    {
        $data = $this->requestValidatorFactory->make(EnableDiscordNotificationsRequestValidator::class)->validate(
            $request->getParsedBody()
        );

        $user = $request->getAttribute('user');
        $this->userSettingsService->setupDiscordNotifications($user, $data['discordWebhookUrl']);

        return $this->responseFormatter->asJSONMessage($response, 200, 'settings saved');
    }

    private function enableTelegramNotifications(Request $request, Response $response): Response
    {
        if (! $this->isVerified($request)) {
            return $this->unverifiedAccountResponse($response);
        }

        if (! $this->isTelegramConfigured()) {
            return $this->responseFormatter->asJSONErrors(
                $response->withStatus(400),
                'Telegram notifications are not configured'
            );
        }

        $data = $this->requestValidatorFactory->make(EnableTelegramNotificationsRequestValidator::class)->validate(
            $request->getParsedBody()
        );

        $user = $request->getAttribute('user');
        $this->userSettingsService->setupTelegramNotifications($user, $data['telegramChatId']);

        return $this->responseFormatter->asJSONMessage($response, 200, 'settings saved');
    }

    private function disableNtfyNotifications(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        $this->userSettingsService->disableNtfyNotifications($user);
        return $this->responseFormatter->asJSONMessage($response, 200, 'settings saved');
    }
    private function disableDiscordNotifications(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        $this->userSettingsService->disableDiscordNotifications($user);
        return $this->responseFormatter->asJSONMessage($response, 200, 'settings saved');
    }

    private function disableTelegramNotifications(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        $this->userSettingsService->disableTelegramNotifications($user);
        return $this->responseFormatter->asJSONMessage($response, 200, 'settings saved');
    }

    private function setNotificationTime(Request $request, Response $response): Response
    {
        $data = $this->requestValidatorFactory->make(SetNotificationTimeRequestValidator::class)->validate(
            $request->getParsedBody()
        );

        $user = $request->getAttribute('user');
        $this->userSettingsService->setNotificationTime(
            $user,
            NotificationTime::from($data['notificationTime'])
        );
        return $this->responseFormatter->asJSONMessage($response, 200, 'settings saved');
    }

    private function setCalendarWeightLevels(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        if (! $this->calendarPreferencesService->canCustomize($user)) {
            return $this->responseFormatter->asJSONMessage(
                $response,
                403,
                'Calendar weights are a Pro feature'
            );
        }

        $data = $this->requestValidatorFactory->make(SetCalendarWeightLevelsRequestValidator::class)->validate(
            $request->getParsedBody()
        );

        $this->userSettingsService->setCalendarWeightLevels(
            $user,
            WeightLevel::from($data['popularWeightLevel']),
            WeightLevel::from($data['premieresWeightLevel'])
        );

        return $this->responseFormatter->asJSONMessage($response, 200, 'settings saved');
    }

    private function setCalendarGenres(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        if (! $this->calendarPreferencesService->canCustomize($user)) {
            return $this->responseFormatter->asJSONMessage(
                $response,
                403,
                'Calendar filters are a Pro feature'
            );
        }

        $data = $this->requestValidatorFactory->make(SetCalendarGenresRequestValidator::class)->validate(
            $request->getParsedBody()
        );

        if ($data['tab'] === 'popular') {
            $this->userSettingsService->setPopularGenres($user, $data['genres']);
        } else {
            $this->userSettingsService->setPremieresGenres($user, $data['genres']);
        }

        return $this->responseFormatter->asJSONMessage($response, 200, 'settings saved');
    }

    private function setCalendarNetworks(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        if (! $this->calendarPreferencesService->canCustomize($user)) {
            return $this->responseFormatter->asJSONMessage(
                $response,
                403,
                'Calendar filters are a Pro feature'
            );
        }

        $data = $this->requestValidatorFactory->make(SetCalendarNetworksRequestValidator::class)->validate(
            $request->getParsedBody()
        );

        if ($data['tab'] === 'popular') {
            $this->userSettingsService->setPopularNetworks($user, $data['networks']);
        } else {
            $this->userSettingsService->setPremieresNetworks($user, $data['networks']);
        }

        return $this->responseFormatter->asJSONMessage($response, 200, 'settings saved');
    }

    private function setCalendarCountries(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        if (! $this->calendarPreferencesService->canCustomize($user)) {
            return $this->responseFormatter->asJSONMessage(
                $response,
                403,
                'Calendar filters are a Pro feature'
            );
        }

        $data = $this->requestValidatorFactory->make(SetCalendarCountriesRequestValidator::class)->validate(
            $request->getParsedBody()
        );

        if ($data['tab'] === 'popular') {
            $this->userSettingsService->setPopularCountries($user, $data['countries']);
        } else {
            $this->userSettingsService->setPremieresCountries($user, $data['countries']);
        }

        return $this->responseFormatter->asJSONMessage($response, 200, 'settings saved');
    }

    private function handleIcsFeedAction(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        if (! $this->icsFeedService->canUse($user)) {
            return $this->responseFormatter->asJSONMessage(
                $response,
                403,
                'Calendar feed is a Pro feature'
            );
        }

        $data = $this->requestValidatorFactory->make(IcsFeedActionRequestValidator::class)->validate(
            $request->getParsedBody()
        );

        switch ($data['icsFeedAction']) {
            case 'generate':
                if (! $this->isVerified($request)) {
                    return $this->responseFormatter->asJSONMessage(
                        $response,
                        403,
                        'Please verify your email to use the calendar feed'
                    );
                }
                $this->icsFeedService->generateToken($user);
                $message = 'calendar feed created';
                break;

            case 'regenerate':
                if (! $this->isVerified($request)) {
                    return $this->responseFormatter->asJSONMessage(
                        $response,
                        403,
                        'Please verify your email to use the calendar feed'
                    );
                }
                $this->icsFeedService->resetToken($user);
                $message = 'calendar feed link reset';
                break;

            case 'disable':
                $this->icsFeedService->disable($user);
                $message = 'calendar feed disabled';
                break;

            default:
                return $this->responseFormatter->asJSONErrors($response->withStatus(400), 'bad request');
        }

        return $this->responseFormatter->asJSONMessage($response, 200, $message);
    }

    private function setIcsNotificationsOnly(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        if (! $this->icsFeedService->canUse($user)) {
            return $this->responseFormatter->asJSONMessage(
                $response,
                403,
                'Calendar feed is a Pro feature'
            );
        }

        $data = $this->requestValidatorFactory->make(SetIcsNotificationsOnlyRequestValidator::class)->validate(
            $request->getParsedBody()
        );

        $this->icsFeedService->setNotificationsOnly($user, (bool) $data['icsNotificationsOnly']);

        return $this->responseFormatter->asJSONMessage($response, 200, 'settings saved');
    }

    public function sendTestNtfyMessage(Request $request, Response $response): Response
    {
        if (! $this->isVerified($request)) {
            return $this->unverifiedAccountResponse($response);
        }

        $user = $request->getAttribute('user');

        $topic = $user->getNtfyTopic();

        $this->ntfyService->sendNotification($topic, 'Test', 'This is a test message');

        return $this->responseFormatter->asJSONMessage($response, 200, 'test notification sent');
    }

    public function sendTestDiscordMessage(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');

        $this->discordNotification->send(
            new NotificationMessage(
                $user->getDiscordWebhookUrl(),
                'It works!',
                'This is a test message from',
                $this->config->get('app_url')
            )
        );

        return $this->responseFormatter->asJSONMessage($response, 200, 'test notification sent');
    }

    public function sendTestTelegramMessage(Request $request, Response $response): Response
    {
        if (! $this->isVerified($request)) {
            return $this->unverifiedAccountResponse($response);
        }

        if (! $this->isTelegramConfigured()) {
            return $this->responseFormatter->asJSONErrors(
                $response->withStatus(400),
                'Telegram notifications are not configured'
            );
        }

        $user = $request->getAttribute('user');
        $chatId = $user->getTelegramChatId();

        if ($chatId === null) {
            return $this->responseFormatter->asJSONErrors(
                $response->withStatus(400),
                'Telegram notifications are not enabled'
            );
        }

        try {
            $this->telegramNotification->send(
                new NotificationMessage(
                    $chatId,
                    'It works!',
                    'This is a test message from',
                    $this->config->get('app_url')
                )
            );
        } catch (NotificationFailedException $e) {
            return $this->responseFormatter->asJSONErrors(
                $response->withStatus(400),
                $e->getMessage()
            );
        }

        return $this->responseFormatter->asJSONMessage($response, 200, 'test notification sent');
    }

    private function isTelegramConfigured(): bool
    {
        return trim((string) $this->config->get('telegram.bot_token', '')) !== '';
    }

    private function isVerified(Request $request): bool
    {
        return $request->getAttribute('user')->getVerifiedAt() !== null;
    }

    private function unverifiedAccountResponse(Response $response): Response
    {
        return $this->responseFormatter->asJSONMessage(
            $response,
            403,
            'Please verify your email to use notifications'
        );
    }
}
