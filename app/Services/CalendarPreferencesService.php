<?php

declare(strict_types=1);

namespace App\Services;

use App\Config;
use App\Contracts\UserInterface;
use App\Enum\WeightLevel;

class CalendarPreferencesService
{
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
}
