<?php

declare(strict_types=1);

namespace App\Services;

use App\Config;
use App\Entity\User;
use App\Enum\NotificationTime;
use App\Enum\WeightLevel;
use App\Services\UrlProtectionService;
use Doctrine\ORM\EntityManager;
use RuntimeException;

class UserSettingsService
{
    public function __construct(
        private readonly EntityManager $entityManager,
        private readonly NtfyService $ntfyService,
        private readonly Config $config,

    ) {}

    public function setStartOfWeek(User $user, bool $startOfWeekSunday): void
    {
        $user->setStartOfWeekSunday($startOfWeekSunday);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    public function setShowHoverDetails(User $user, bool $showHoverDetails): void
    {
        $user->setShowHoverDetails($showHoverDetails);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    public function setNotificationTime(User $user, NotificationTime $notificationTime): void
    {
        $user->setNotificationTime($notificationTime);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    public function setCalendarWeightLevels(
        User $user,
        WeightLevel $popularWeightLevel,
        WeightLevel $premieresWeightLevel
    ): void {
        $user->setPopularWeightLevel($popularWeightLevel);
        $user->setPremieresWeightLevel($premieresWeightLevel);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    public function setPopularGenres(User $user, array $genres): void
    {
        $user->setPopularGenres($genres);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    public function setPremieresGenres(User $user, array $genres): void
    {
        $user->setPremieresGenres($genres);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    public function setPopularNetworks(User $user, array $networks): void
    {
        $user->setPopularNetworks($networks);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    public function setPremieresNetworks(User $user, array $networks): void
    {
        $user->setPremieresNetworks($networks);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    public function setPopularCountries(User $user, array $countries): void
    {
        $user->setPopularCountries($countries);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    public function setPremieresCountries(User $user, array $countries): void
    {
        $user->setPremieresCountries($countries);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    public function setupNtfyNotifications(User $user, string $notificationsPassword): void
    {
        $topic = $this->generateAndCheckTopic();
        $user->setNtfyTopic($topic);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        try {
            $this->ntfyService->createUser($user->getEmail(), $notificationsPassword, $topic);
        } catch (RuntimeException $e) {
            $user->setNtfyTopic(null);
            $this->entityManager->persist($user);
            $this->entityManager->flush();
            throw $e;
        }
    }

    public function setupDiscordNotifications(User $user, string $discordWebhookUrl): void
    {
        $urlProtector = new UrlProtectionService($this->config->get('url_secret_key'));
        $encryptedUrl = $urlProtector->encrypt($discordWebhookUrl);

        $user->setDiscordWebhookUrl($encryptedUrl);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    public function setupTelegramNotifications(User $user, string $telegramChatId): void
    {
        $user->setTelegramChatId($telegramChatId);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    public function disableNtfyNotifications(User $user): void
    {
        $topic = $user->getNtfyTopic();
        $user->setNtfyTopic(null);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        try {
            $this->ntfyService->deleteUser($user->getEmail());
        } catch (RuntimeException $e) {
            $user->setNtfyTopic($topic);
            $this->entityManager->persist($user);
            $this->entityManager->flush();
            throw $e;
        }
    }
    public function disableDiscordNotifications(User $user): void
    {
        $user->setDiscordWebhookUrl(null);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    public function disableTelegramNotifications(User $user): void
    {
        $user->setTelegramChatId(null);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    private function generateAndCheckTopic(): string
    {
        $topic = $this->ntfyService->generateTopic();
        if ($this->entityManager->getRepository(User::class)->findOneBy(['ntfyTopic' => $topic])) {
            $topic = $this->generateAndCheckTopic();
        }
        return $topic;
    }
}
