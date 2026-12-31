<?php

declare(strict_types=1);

namespace App\Services;

use App\Config;
use App\Contracts\UserInterface;
use App\Enum\Limit;

class EntitlementService
{
    private const FREE_SHARED_LISTS = 5;

    public function __construct(
        private readonly Config $config
    ) {}

    public function isPro(UserInterface $user): bool
    {
        if ((bool) $this->config->get('pro.unlock_all', false)) {
            return true;
        }

        $emails = $this->config->get('pro.emails', []);
        if (! is_array($emails)) {
            return false;
        }

        return in_array(strtolower(trim($user->getEmail())), $emails, true);
    }

    /**
     * Returns the user's limit for the given feature, or null when unlimited.
     */
    public function limit(UserInterface $user, Limit $limit): ?int
    {
        return match ($limit) {
            Limit::SharedLists => $this->isPro($user) ? null : self::FREE_SHARED_LISTS,
        };
    }
}
