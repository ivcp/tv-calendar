<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Contracts\RequestValidatorFactoryInterface;
use App\Enum\ScheduleType;
use App\RequestValidators\ScheduleRequestValidator;
use App\ResponseFormatter;
use App\Services\CalendarPreferencesService;
use App\Services\CalendarService;
use App\Services\RequestService;
use App\Services\ShowService;
use DateTimeImmutable;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use Slim\Views\Twig;

class CalendarController
{
    public function __construct(
        private readonly Twig $twig,
        private readonly CalendarService $calendarService,
        private readonly RequestService $requestService,
        private readonly ResponseFormatter $responseFormatter,
        private readonly RequestValidatorFactoryInterface $requestValidatorFactory,
        private readonly CalendarPreferencesService $calendarPreferencesService,
        private readonly ShowService $showService,
    ) {}

    public function index(Request $request, Response $response): Response
    {
        return $this->twig->render(
            $response,
            'calendar/index.twig',
            $this->calendarPreferencesData($request)
        );
    }

    public function getMonth(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        $month = $request->getAttribute('year') . '-' . $request->getAttribute('month');

        if ($this->requestService->isXhr($request)) {
            $args = $this->requestValidatorFactory
                ->make(ScheduleRequestValidator::class)
                ->validate($request->getQueryParams());

            $episodes = $this->calendarService->getSchedule(
                $month,
                $args['tz'],
                ScheduleType::from($args['schedule']),
                $user,
                isset($args['shows']) ? $args['shows'] : []
            );
            return $this->responseFormatter->asJSON($response, 200, $episodes);
        }

        return $this->twig->render(
            $response,
            'calendar/index.twig',
            array_merge(
                [
                    'month' => $month,
                    'page_robots' => $this->isIndexableMonth($month) ? null : 'noindex, follow',
                ],
                $this->calendarPreferencesData($request)
            )
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function calendarPreferencesData(Request $request): array
    {
        $user = $request->getAttribute('user');
        $canCustomize = $this->calendarPreferencesService->canCustomize($user);

        return [
            'showHoverDetails' => $user?->getShowHoverDetails() ?? false,
            'canCustomizeCalendar' => $canCustomize,
            'popularWeightLevel' => $this->calendarPreferencesService->popularLevelFor($user)->value,
            'premieresWeightLevel' => $this->calendarPreferencesService->premieresLevelFor($user)->value,
            'popularGenres' => $this->calendarPreferencesService->popularGenresFor($user),
            'premieresGenres' => $this->calendarPreferencesService->premieresGenresFor($user),
            'popularNetworks' => $this->calendarPreferencesService->popularNetworksFor($user),
            'premieresNetworks' => $this->calendarPreferencesService->premieresNetworksFor($user),
            'popularCountries' => $this->calendarPreferencesService->popularCountriesFor($user),
            'premieresCountries' => $this->calendarPreferencesService->premieresCountriesFor($user),
            'noCountryValue' => CalendarPreferencesService::NO_COUNTRY,
            'hasSavedCalendarPreferences' => ! $canCustomize
                && $this->calendarPreferencesService->hasStoredPreferences($user),
        ];
    }

    public function networks(Request $request, Response $response): Response
    {
        $query = trim((string) ($request->getQueryParams()['q'] ?? ''));
        if (mb_strlen($query) < 2) {
            return $this->responseFormatter->asJSON($response, 200, []);
        }

        $query = mb_substr($query, 0, 100);
        return $this->responseFormatter->asJSON(
            $response,
            200,
            $this->showService->searchNetworks($query)
        );
    }

    public function countries(Request $request, Response $response): Response
    {
        return $this->responseFormatter->asJSON(
            $response,
            200,
            $this->showService->getCountries()
        );
    }

    /**
     * Index the current month and its two neighbours only.
     */
    private function isIndexableMonth(string $month): bool
    {
        // The route regex guarantees "YYYY-MM".
        $target = new DateTimeImmutable($month . '-01');
        $current = (new DateTimeImmutable('first day of this month'))->setTime(0, 0);

        return $target >= $current->modify('-2 months')
            && $target <= $current->modify('+2 months');
    }
}
