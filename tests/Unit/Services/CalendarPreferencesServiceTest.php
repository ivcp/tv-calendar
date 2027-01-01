<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Config;
use App\Entity\User;
use App\Enum\WeightLevel;
use App\Services\CalendarPreferencesService;
use App\Services\EntitlementService;
use PHPUnit\Framework\TestCase;

final class CalendarPreferencesServiceTest extends TestCase
{
    public function testThresholdMovesRelativeToConfiguredDefault(): void
    {
        $service = $this->service();

        $this->assertSame(100, $service->threshold(WeightLevel::Fewer, 99, 5, 10));
        $this->assertSame(99, $service->threshold(WeightLevel::Default, 99, 5, 10));
        $this->assertSame(89, $service->threshold(WeightLevel::More, 99, 5, 10));

        $this->assertSame(90, $service->threshold(WeightLevel::Fewer, 70, 20, 20));
        $this->assertSame(70, $service->threshold(WeightLevel::Default, 70, 20, 20));
        $this->assertSame(50, $service->threshold(WeightLevel::More, 70, 20, 20));
    }

    public function testThresholdIsClampedToTheWeightRange(): void
    {
        $service = $this->service();

        $this->assertSame(100, $service->threshold(WeightLevel::Fewer, 100, 5, 10));
        $this->assertSame(0, $service->threshold(WeightLevel::More, 0, 5, 10));
    }

    public function testGuestAndFreeUsersGetTheConfiguredDefaults(): void
    {
        $service = $this->service();
        $freeUser = $this->user('free@example.com', WeightLevel::More, WeightLevel::Fewer);

        $this->assertFalse($service->canCustomize($freeUser));
        $this->assertSame(99, $service->popularWeightFor(null));
        $this->assertSame(70, $service->premieresWeightFor(null));
        $this->assertSame(99, $service->popularWeightFor($freeUser));
        $this->assertSame(70, $service->premieresWeightFor($freeUser));
    }

    public function testProUserGetsTheirSavedLevels(): void
    {
        $service = $this->service();
        $proUser = $this->user('pro@example.com', WeightLevel::More, WeightLevel::Fewer);

        $this->assertTrue($service->canCustomize($proUser));
        $this->assertSame(89, $service->popularWeightFor($proUser));
        $this->assertSame(90, $service->premieresWeightFor($proUser));
    }

    public function testProUserWithoutSavedLevelsGetsDefaults(): void
    {
        $service = $this->service();
        $proUser = $this->user('pro@example.com');

        $this->assertSame(99, $service->popularWeightFor($proUser));
        $this->assertSame(70, $service->premieresWeightFor($proUser));
    }

    public function testGuestAndFreeUsersHaveNoGenreFilters(): void
    {
        $service = $this->service();
        $freeUser = $this->user('free@example.com');
        $freeUser->setPopularGenres(['Drama']);
        $freeUser->setPremieresGenres(['Comedy']);

        $this->assertSame([], $service->popularGenresFor(null));
        $this->assertSame([], $service->premieresGenresFor(null));
        $this->assertSame([], $service->popularGenresFor($freeUser));
        $this->assertSame([], $service->premieresGenresFor($freeUser));
    }

    public function testProUserGetsIndependentSanitizedGenreFilters(): void
    {
        $service = $this->service();
        $proUser = $this->user('pro@example.com');
        $proUser->setPopularGenres(['Drama', 'Drama', 'NotAGenre']);
        $proUser->setPremieresGenres(['Comedy']);

        $this->assertSame(['Drama'], $service->popularGenresFor($proUser));
        $this->assertSame(['Comedy'], $service->premieresGenresFor($proUser));
    }

    public function testHasStoredPreferencesIncludesGenresAndNetworks(): void
    {
        $service = $this->service();
        $user = $this->user('user@example.com');
        $this->assertFalse($service->hasStoredPreferences($user));

        $user->setPopularGenres(['Drama']);
        $this->assertTrue($service->hasStoredPreferences($user));

        $otherUser = $this->user('other@example.com');
        $otherUser->setPremieresNetworks(['Netflix']);
        $this->assertTrue($service->hasStoredPreferences($otherUser));

        $countryUser = $this->user('country@example.com');
        $countryUser->setPopularCountries(['Japan']);
        $this->assertTrue($service->hasStoredPreferences($countryUser));
    }

    public function testGuestAndFreeUsersHaveNoCountryFilters(): void
    {
        $service = $this->service();
        $freeUser = $this->user('free@example.com');
        $freeUser->setPopularCountries(['United States']);
        $freeUser->setPremieresCountries(['Japan']);

        $this->assertSame([], $service->popularCountriesFor(null));
        $this->assertSame([], $service->premieresCountriesFor(null));
        $this->assertSame([], $service->popularCountriesFor($freeUser));
        $this->assertSame([], $service->premieresCountriesFor($freeUser));
    }

    public function testProUserGetsIndependentSanitizedCountryFilters(): void
    {
        $service = $this->service();
        $proUser = $this->user('pro@example.com');
        $proUser->setPopularCountries([
            ' United States ',
            'United States',
            '',
            CalendarPreferencesService::NO_COUNTRY,
        ]);
        $proUser->setPremieresCountries(['Japan']);

        $this->assertSame(
            ['United States', CalendarPreferencesService::NO_COUNTRY],
            $service->popularCountriesFor($proUser)
        );
        $this->assertSame(['Japan'], $service->premieresCountriesFor($proUser));
    }

    public function testGuestAndFreeUsersHaveNoNetworkFilters(): void
    {
        $service = $this->service();
        $freeUser = $this->user('free@example.com');
        $freeUser->setPopularNetworks(['HBO']);
        $freeUser->setPremieresNetworks(['Netflix']);

        $this->assertSame([], $service->popularNetworksFor(null));
        $this->assertSame([], $service->premieresNetworksFor(null));
        $this->assertSame([], $service->popularNetworksFor($freeUser));
        $this->assertSame([], $service->premieresNetworksFor($freeUser));
    }

    public function testProUserGetsIndependentSanitizedNetworkFilters(): void
    {
        $service = $this->service();
        $proUser = $this->user('pro@example.com');
        $proUser->setPopularNetworks([' HBO ', 'HBO', '', '']);
        $proUser->setPremieresNetworks(['Netflix']);

        $this->assertSame(['HBO'], $service->popularNetworksFor($proUser));
        $this->assertSame(['Netflix'], $service->premieresNetworksFor($proUser));
    }

    private function service(): CalendarPreferencesService
    {
        $config = new Config([
            'popular_weight' => 99,
            'premieres_weight' => 70,
            'pro' => [
                'unlock_all' => false,
                'emails' => ['pro@example.com'],
            ],
        ]);

        return new CalendarPreferencesService($config, new EntitlementService($config));
    }

    private function user(
        string $email,
        ?WeightLevel $popular = null,
        ?WeightLevel $premieres = null
    ): User {
        $user = new User();
        $user->setEmail($email);
        $user->setPopularWeightLevel($popular);
        $user->setPremieresWeightLevel($premieres);

        return $user;
    }
}
