<?php

declare(strict_types=1);

namespace Tests\Unit\Controllers;

use App\Config;
use App\Contracts\RequestValidatorFactoryInterface;
use App\Controllers\CalendarController;
use App\Enum\WeightLevel;
use App\ResponseFormatter;
use App\Services\CalendarPreferencesService;
use App\Services\CalendarService;
use App\Services\RequestService;
use App\Services\ShowService;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;
use Slim\Views\Twig;

class CalendarControllerTest extends TestCase
{
    public function testItIndexesTheCurrentMonth(): void
    {
        $payload = $this->renderMonth($this->month(0));

        $this->assertNull($payload['page_robots']);
    }

    public function testItIndexesTheMonthTwoMonthsAgo(): void
    {
        $payload = $this->renderMonth($this->month(-2));

        $this->assertNull($payload['page_robots']);
    }

    public function testItNoindexesTheMonthThreeMonthsAgo(): void
    {
        $payload = $this->renderMonth($this->month(-3));

        $this->assertSame('noindex, follow', $payload['page_robots']);
    }

    public function testItIndexesTheMonthTwoMonthsAhead(): void
    {
        $payload = $this->renderMonth($this->month(2));

        $this->assertNull($payload['page_robots']);
    }

    public function testItNoindexesTheMonthThreeMonthsAhead(): void
    {
        $payload = $this->renderMonth($this->month(3));

        $this->assertSame('noindex, follow', $payload['page_robots']);
    }

    public function testItNoindexesTheEdgesOfTheRouteRange(): void
    {
        $payload = $this->renderMonth('1920-01');

        $this->assertSame('noindex, follow', $payload['page_robots']);
    }

    public function testItStillPassesTheMonthToTheTemplate(): void
    {
        $month = $this->month(-1);

        $this->assertSame($month, $this->renderMonth($month)['month']);
    }

    public function testItPassesCalendarPreferenceDataToTheTemplate(): void
    {
        $payload = $this->renderMonth($this->month(0));

        $this->assertFalse($payload['showHoverDetails']);
        $this->assertFalse($payload['canCustomizeCalendar']);
        $this->assertSame('default', $payload['popularWeightLevel']);
        $this->assertSame('default', $payload['premieresWeightLevel']);
        $this->assertSame([], $payload['popularGenres']);
        $this->assertSame([], $payload['premieresGenres']);
        $this->assertSame([], $payload['popularNetworks']);
        $this->assertSame([], $payload['premieresNetworks']);
        $this->assertSame([], $payload['popularCountries']);
        $this->assertSame([], $payload['premieresCountries']);
        $this->assertFalse($payload['hasSavedCalendarPreferences']);
    }

    public function testItReturnsCountriesForTheCountryFilter(): void
    {
        $showService = $this->createMock(ShowService::class);
        $showService->expects($this->once())
            ->method('getCountries')
            ->willReturn(['United States', 'Japan']);

        $controller = new CalendarController(
            $this->createMock(Twig::class),
            $this->createMock(CalendarService::class),
            $this->createMock(RequestService::class),
            new ResponseFormatter(new Config(['json_tags' => JSON_UNESCAPED_SLASHES])),
            $this->createMock(RequestValidatorFactoryInterface::class),
            $this->createMock(CalendarPreferencesService::class),
            $showService,
        );

        $request = (new ServerRequestFactory())->createServerRequest('GET', '/countries');
        $response = $controller->countries($request, new Response());

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(
            ['United States', 'Japan'],
            json_decode((string) $response->getBody(), true)
        );
    }

    public function testItSearchesNetworksForTheAutocomplete(): void
    {
        $showService = $this->createMock(ShowService::class);
        $showService->expects($this->once())
            ->method('searchNetworks')
            ->with('net')
            ->willReturn(['Netflix']);

        $controller = new CalendarController(
            $this->createMock(Twig::class),
            $this->createMock(CalendarService::class),
            $this->createMock(RequestService::class),
            new ResponseFormatter(new Config(['json_tags' => JSON_UNESCAPED_SLASHES])),
            $this->createMock(RequestValidatorFactoryInterface::class),
            $this->createMock(CalendarPreferencesService::class),
            $showService,
        );

        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/networks')
            ->withQueryParams(['q' => 'net']);

        $response = $controller->networks($request, new Response());

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['Netflix'], json_decode((string) $response->getBody(), true));
    }

    private function month(int $offset): string
    {
        return (new DateTimeImmutable('first day of this month'))
            ->modify(sprintf('%+d months', $offset))
            ->format('Y-m');
    }

    /**
     * @return array<string, mixed> The data the controller hands to Twig.
     */
    private function renderMonth(string $month): array
    {
        $payload = [];

        $twig = $this->createMock(Twig::class);
        $twig->expects($this->once())
            ->method('render')
            ->willReturnCallback(
                function ($response, string $template, array $data) use (&$payload) {
                    $this->assertSame('calendar/index.twig', $template);
                    $payload = $data;

                    return $response;
                }
            );

        $requestService = $this->createMock(RequestService::class);
        $requestService->method('isXhr')->willReturn(false);

        $calendarPreferencesService = $this->createMock(CalendarPreferencesService::class);
        $calendarPreferencesService->method('canCustomize')->willReturn(false);
        $calendarPreferencesService->method('popularLevelFor')->willReturn(WeightLevel::Default);
        $calendarPreferencesService->method('premieresLevelFor')->willReturn(WeightLevel::Default);
        $calendarPreferencesService->method('popularGenresFor')->willReturn([]);
        $calendarPreferencesService->method('premieresGenresFor')->willReturn([]);
        $calendarPreferencesService->method('popularNetworksFor')->willReturn([]);
        $calendarPreferencesService->method('premieresNetworksFor')->willReturn([]);
        $calendarPreferencesService->method('popularCountriesFor')->willReturn([]);
        $calendarPreferencesService->method('premieresCountriesFor')->willReturn([]);
        $calendarPreferencesService->method('hasStoredPreferences')->willReturn(false);

        $controller = new CalendarController(
            $twig,
            $this->createMock(CalendarService::class),
            $requestService,
            $this->createMock(ResponseFormatter::class),
            $this->createMock(RequestValidatorFactoryInterface::class),
            $calendarPreferencesService,
            $this->createMock(ShowService::class),
        );

        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', '/' . $month)
            ->withAttribute('year', substr($month, 0, 4))
            ->withAttribute('month', substr($month, 5, 2));

        $controller->getMonth($request, new Response());

        return $payload;
    }
}
