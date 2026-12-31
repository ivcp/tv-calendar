<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Config;
use App\Entity\User;
use App\Enum\Limit;
use App\Services\EntitlementService;
use PHPUnit\Framework\TestCase;

final class EntitlementServiceTest extends TestCase
{
    public function testFreeUserHasFreeLimits(): void
    {
        $service = $this->service();

        $user = $this->user('user@example.com');

        $this->assertFalse($service->isPro($user));
        $this->assertSame(5, $service->limit($user, Limit::SharedLists));
    }

    public function testAllowlistedEmailIsPro(): void
    {
        $service = $this->service(['pro@example.com']);

        $user = $this->user(' Pro@Example.COM ');

        $this->assertTrue($service->isPro($user));
        $this->assertNull($service->limit($user, Limit::SharedLists));
    }

    public function testUnlockAllMakesEveryUserPro(): void
    {
        $service = $this->service([], true);

        $user = $this->user('user@example.com');

        $this->assertTrue($service->isPro($user));
        $this->assertNull($service->limit($user, Limit::SharedLists));
    }

    /**
     * @param array<int, string> $emails
     */
    private function service(array $emails = [], bool $unlockAll = false): EntitlementService
    {
        return new EntitlementService(new Config([
            'pro' => [
                'unlock_all' => $unlockAll,
                'emails' => $emails,
            ],
        ]));
    }

    private function user(string $email): User
    {
        $user = new User();
        $user->setEmail($email);

        return $user;
    }
}
