<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Enum\NotificationTime;
use App\Enum\WeightLevel;
use DateTime;

interface UserInterface
{
    public function getId(): int;
    public function getPassword(): ?string;
    public function setPassword(?string $password): self;
    public function getRememberKey(): ?string;
    public function setRememberKey(?string $rememberKey): self;
    public function getEmail(): string;
    public function getVerifiedAt(): ?DateTime;
    public function setVerifiedAt(DateTime $date): self;
    public function setUpdatedAt(DateTime $date): self;
    public function getStartOfWeekSunday(): bool;
    public function getShowHoverDetails(): bool;
    public function setShowHoverDetails(bool $showHoverDetails): self;
    public function getNtfyTopic(): ?string;
    public function setNtfyTopic(?string $ntfyTopic): self;
    public function getDiscordWebhookUrl(): ?string;
    public function getTelegramChatId(): ?string;
    public function getNotificationTime(): NotificationTime;
    public function setNotificationTime(NotificationTime $notificationTime): self;
    public function getPopularWeightLevel(): ?WeightLevel;
    public function setPopularWeightLevel(?WeightLevel $popularWeightLevel): self;
    public function getPremieresWeightLevel(): ?WeightLevel;
    public function setPremieresWeightLevel(?WeightLevel $premieresWeightLevel): self;
    public function getPopularGenres(): array;
    public function setPopularGenres(array $popularGenres): self;
    public function getPremieresGenres(): array;
    public function setPremieresGenres(array $premieresGenres): self;
    public function getPopularNetworks(): array;
    public function setPopularNetworks(array $popularNetworks): self;
    public function getPremieresNetworks(): array;
    public function setPremieresNetworks(array $premieresNetworks): self;
    public function getPopularCountries(): array;
    public function setPopularCountries(array $popularCountries): self;
    public function getPremieresCountries(): array;
    public function setPremieresCountries(array $premieresCountries): self;
    public function getIcsToken(): ?string;
    public function setIcsToken(?string $icsToken): self;
    public function getIcsNotificationsOnly(): bool;
    public function setIcsNotificationsOnly(bool $icsNotificationsOnly): self;
}
