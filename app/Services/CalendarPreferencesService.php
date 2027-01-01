<?php

declare(strict_types=1);

namespace App\Services;

use App\Config;
use App\Contracts\UserInterface;
use App\Enum\Genres;
use App\Enum\WeightLevel;

class CalendarPreferencesService
{
    public const NO_COUNTRY = '__no_country__';

    private const POPULAR_FEWER_OFFSET = 5;
    private const POPULAR_MORE_OFFSET = 10;
    private const PREMIERES_FEWER_OFFSET = 20;
    private const PREMIERES_MORE_OFFSET = 20;
    private const MIN_WEIGHT = 0;
    private const MAX_WEIGHT = 100;

    public function __construct(
        private readonly Config $config,
        private readonly EntitlementService $entitlementService,
    ) {}

    public function canCustomize(?UserInterface $user): bool
    {
        return $user !== null && $this->entitlementService->isPro($user);
    }

    public function popularLevelFor(?UserInterface $user): WeightLevel
    {
        if (! $this->canCustomize($user)) {
            return WeightLevel::Default;
        }

        return $user->getPopularWeightLevel() ?? WeightLevel::Default;
    }

    public function premieresLevelFor(?UserInterface $user): WeightLevel
    {
        if (! $this->canCustomize($user)) {
            return WeightLevel::Default;
        }

        return $user->getPremieresWeightLevel() ?? WeightLevel::Default;
    }

    public function popularGenresFor(?UserInterface $user): array
    {
        if (! $this->canCustomize($user)) {
            return [];
        }

        return $this->sanitizeGenres($user->getPopularGenres());
    }

    public function premieresGenresFor(?UserInterface $user): array
    {
        if (! $this->canCustomize($user)) {
            return [];
        }

        return $this->sanitizeGenres($user->getPremieresGenres());
    }

    public function popularNetworksFor(?UserInterface $user): array
    {
        if (! $this->canCustomize($user)) {
            return [];
        }

        return $this->sanitizeNetworks($user->getPopularNetworks());
    }

    public function premieresNetworksFor(?UserInterface $user): array
    {
        if (! $this->canCustomize($user)) {
            return [];
        }

        return $this->sanitizeNetworks($user->getPremieresNetworks());
    }

    public function popularCountriesFor(?UserInterface $user): array
    {
        if (! $this->canCustomize($user)) {
            return [];
        }

        return $this->sanitizeCountries($user->getPopularCountries());
    }

    public function premieresCountriesFor(?UserInterface $user): array
    {
        if (! $this->canCustomize($user)) {
            return [];
        }

        return $this->sanitizeCountries($user->getPremieresCountries());
    }

    public function hasStoredPreferences(?UserInterface $user): bool
    {
        return $user !== null
            && (
                $user->getPopularWeightLevel() !== null
                || $user->getPremieresWeightLevel() !== null
                || $user->getPopularGenres() !== []
                || $user->getPremieresGenres() !== []
                || $user->getPopularNetworks() !== []
                || $user->getPremieresNetworks() !== []
                || $user->getPopularCountries() !== []
                || $user->getPremieresCountries() !== []
            );
    }

    public function popularWeightFor(?UserInterface $user): int
    {
        return $this->threshold(
            $this->popularLevelFor($user),
            (int) $this->config->get('popular_weight'),
            self::POPULAR_FEWER_OFFSET,
            self::POPULAR_MORE_OFFSET
        );
    }

    public function premieresWeightFor(?UserInterface $user): int
    {
        return $this->threshold(
            $this->premieresLevelFor($user),
            (int) $this->config->get('premieres_weight'),
            self::PREMIERES_FEWER_OFFSET,
            self::PREMIERES_MORE_OFFSET
        );
    }

    public function threshold(
        WeightLevel $level,
        int $defaultWeight,
        int $fewerOffset,
        int $moreOffset
    ): int {
        $weight = match ($level) {
            WeightLevel::Fewer => $defaultWeight + $fewerOffset,
            WeightLevel::Default => $defaultWeight,
            WeightLevel::More => $defaultWeight - $moreOffset,
        };

        return max(self::MIN_WEIGHT, min(self::MAX_WEIGHT, $weight));
    }

    /**
     * @param array<int, mixed> $genres
     * @return string[]
     */
    private function sanitizeGenres(array $genres): array
    {
        $allowed = array_column(
            array_filter(
                Genres::cases(),
                static fn(Genres $genre): bool => $genre !== Genres::Default
            ),
            'value'
        );

        return array_values(array_unique(array_filter(
            $genres,
            static fn(mixed $genre): bool => is_string($genre) && in_array($genre, $allowed, true)
        )));
    }

    /**
     * @param array<int, mixed> $networks
     * @return string[]
     */
    private function sanitizeNetworks(array $networks): array
    {
        $sanitized = [];

        foreach ($networks as $network) {
            if (! is_string($network)) {
                continue;
            }

            $network = trim($network);
            if ($network !== '') {
                $sanitized[] = $network;
            }
        }

        return array_values(array_unique($sanitized));
    }

    /**
     * @param array<int, mixed> $countries
     * @return string[]
     */
    private function sanitizeCountries(array $countries): array
    {
        $sanitized = [];

        foreach ($countries as $country) {
            if (! is_string($country)) {
                continue;
            }

            $country = trim($country);
            if ($country !== '') {
                $sanitized[] = $country;
            }
        }

        return array_values(array_unique($sanitized));
    }
}
