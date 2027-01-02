<?php

declare(strict_types=1);

namespace App\Entity;

use App\Contracts\UserInterface;
use App\Entity\Traits\HasTimestamps;
use App\Enum\NotificationTime;
use App\Enum\WeightLevel;
use DateTime;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\HasLifecycleCallbacks;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\OneToMany;
use Doctrine\ORM\Mapping\Table;

#[Entity, Table('users')]
#[HasLifecycleCallbacks]
class User implements UserInterface
{
    use HasTimestamps;

    #[Id, Column(options: ['unsigned' => true]), GeneratedValue]
    private int $id;

    #[Column(type: 'string', unique: true)]
    private string $email;

    #[Column(type: 'string', nullable: true)]
    private ?string $password;

    #[Column(name: 'remember_key', type: Types::STRING, length: 64, nullable: true)]
    private ?string $rememberKey = null;

    #[Column(name: 'verified_at', nullable: true)]
    private ?DateTime $verifiedAt = null;

    #[Column(name: 'deletion_notice_sent_at', nullable: true)]
    private ?DateTime $deletionNoticeSentAt = null;

    #[Column(name: 'start_of_week_sunday', options: ['default' => false])]
    private bool $startOfWeekSunday;

    #[Column(name: 'show_hover_details', options: ['default' => false])]
    private bool $showHoverDetails = false;

    #[Column(name: 'ntfy_topic', type: Types::STRING, length: 10, nullable: true, unique: true)]
    private ?string $ntfyTopic;

    #[Column(name: 'discord_webhook_url', type: Types::TEXT, nullable: true)]
    private ?string $discordWebhookUrl;

    #[Column(name: 'telegram_chat_id', type: Types::STRING, length: 32, nullable: true)]
    private ?string $telegramChatId = null;

    #[Column(
        name: 'notification_time',
        enumType: NotificationTime::class,
        options: ['default' => NotificationTime::AIRTIME]
    )]
    private NotificationTime $notificationTime;

    #[Column(
        name: 'popular_weight_level',
        length: 10,
        nullable: true,
        enumType: WeightLevel::class
    )]
    private ?WeightLevel $popularWeightLevel = null;

    #[Column(
        name: 'premieres_weight_level',
        length: 10,
        nullable: true,
        enumType: WeightLevel::class
    )]
    private ?WeightLevel $premieresWeightLevel = null;

    #[Column(name: 'popular_genres', type: Types::JSON, nullable: true)]
    private ?array $popularGenres = null;

    #[Column(name: 'premieres_genres', type: Types::JSON, nullable: true)]
    private ?array $premieresGenres = null;

    #[Column(name: 'popular_networks', type: Types::JSON, nullable: true)]
    private ?array $popularNetworks = null;

    #[Column(name: 'premieres_networks', type: Types::JSON, nullable: true)]
    private ?array $premieresNetworks = null;

    #[Column(name: 'popular_countries', type: Types::JSON, nullable: true)]
    private ?array $popularCountries = null;

    #[Column(name: 'premieres_countries', type: Types::JSON, nullable: true)]
    private ?array $premieresCountries = null;

    #[Column(name: 'ics_token', type: Types::STRING, length: 64, nullable: true, unique: true)]
    private ?string $icsToken = null;

    #[Column(name: 'ics_notifications_only', options: ['default' => false])]
    private bool $icsNotificationsOnly = false;


    #[OneToMany(targetEntity: UserShows::class, mappedBy: 'user', cascade: ['persist'])]
    private Collection $userShows;


    public function __construct()
    {
        $this->userShows = new ArrayCollection();
    }



    /**
     * Get userShows
     */
    public function getShows(): Collection
    {
        return $this->userShows;
    }

    /**
     * Set userShows
     *
     * @return  self
     */
    public function addShow(Show $show): User
    {
        $userShow = new UserShows();
        $userShow->setUser($this);
        $userShow->setShow($show);
        $this->userShows->add($userShow);

        return $this;
    }

    /**
     * Get the value of email
     */
    public function getEmail(): string
    {
        return $this->email;
    }

    /**
     * Set the value of email
     *
     * @return  self
     */
    public function setEmail(string $email): User
    {
        $this->email = $email;

        return $this;
    }

    /**
     * Get the value of password
     */
    public function getPassword(): ?string
    {
        return $this->password ?: null;
    }

    /**
     * Set the value of password
     *
     * @return  self
     */
    public function setPassword(?string $password): User
    {
        $this->password = $password;

        return $this;
    }

    /**
     * Get the value of rememberKey
     */
    public function getRememberKey(): ?string
    {
        return $this->rememberKey;
    }

    /**
     * Set the value of rememberKey
     */
    public function setRememberKey(?string $rememberKey): User
    {
        $this->rememberKey = $rememberKey;

        return $this;
    }

    /**
     * Get the value of id
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Get the value of verifiedAt
     */
    public function getVerifiedAt(): ?DateTime
    {
        return $this->verifiedAt;
    }

    public function setVerifiedAt(?DateTime $date): self
    {
        $this->verifiedAt = $date;
        return $this;
    }

    /**
     * Get the value of deletionNoticeSentAt
     */
    public function getDeletionNoticeSentAt(): ?DateTime
    {
        return $this->deletionNoticeSentAt;
    }

    /**
     * Set the value of deletionNoticeSentAt
     */
    public function setDeletionNoticeSentAt(?DateTime $date): self
    {
        $this->deletionNoticeSentAt = $date;

        return $this;
    }

    /**
     * Get the value of startOfWeekSunday
     */
    public function getStartOfWeekSunday(): bool
    {
        return $this->startOfWeekSunday;
    }

    /**
     * Set the value of startOfWeekSunday
     *
     * @return  self
     */
    public function setStartOfWeekSunday(bool $startOfWeekSunday): self
    {
        $this->startOfWeekSunday = $startOfWeekSunday;

        return $this;
    }

    public function getShowHoverDetails(): bool
    {
        return $this->showHoverDetails;
    }

    public function setShowHoverDetails(bool $showHoverDetails): self
    {
        $this->showHoverDetails = $showHoverDetails;

        return $this;
    }

    /**
     * Get the value of ntfyTopic
     */
    public function getNtfyTopic(): ?string
    {
        return $this->ntfyTopic;
    }

    /**
     * Set the value of ntfyTopic
     *
     * @return  self
     */
    public function setNtfyTopic(?string $ntfyTopic): self
    {
        $this->ntfyTopic = $ntfyTopic;

        return $this;
    }

    /**
     * Get the value of notificationTime
     */
    public function getNotificationTime(): NotificationTime
    {
        return $this->notificationTime;
    }

    /**
     * Set the value of notificationTime
     *
     * @return  self
     */
    public function setNotificationTime(NotificationTime $notificationTime): self
    {
        $this->notificationTime = $notificationTime;

        return $this;
    }

    public function getPopularWeightLevel(): ?WeightLevel
    {
        return $this->popularWeightLevel;
    }

    public function setPopularWeightLevel(?WeightLevel $popularWeightLevel): self
    {
        $this->popularWeightLevel = $popularWeightLevel;

        return $this;
    }

    public function getPremieresWeightLevel(): ?WeightLevel
    {
        return $this->premieresWeightLevel;
    }

    public function setPremieresWeightLevel(?WeightLevel $premieresWeightLevel): self
    {
        $this->premieresWeightLevel = $premieresWeightLevel;

        return $this;
    }

    public function getPopularGenres(): array
    {
        return $this->popularGenres ?? [];
    }

    public function setPopularGenres(array $popularGenres): self
    {
        $this->popularGenres = $popularGenres ?: null;

        return $this;
    }

    public function getPremieresGenres(): array
    {
        return $this->premieresGenres ?? [];
    }

    public function setPremieresGenres(array $premieresGenres): self
    {
        $this->premieresGenres = $premieresGenres ?: null;

        return $this;
    }

    public function getPopularNetworks(): array
    {
        return $this->popularNetworks ?? [];
    }

    public function setPopularNetworks(array $popularNetworks): self
    {
        $this->popularNetworks = $popularNetworks ?: null;

        return $this;
    }

    public function getPremieresNetworks(): array
    {
        return $this->premieresNetworks ?? [];
    }

    public function setPremieresNetworks(array $premieresNetworks): self
    {
        $this->premieresNetworks = $premieresNetworks ?: null;

        return $this;
    }

    public function getPopularCountries(): array
    {
        return $this->popularCountries ?? [];
    }

    public function setPopularCountries(array $popularCountries): self
    {
        $this->popularCountries = $popularCountries ?: null;

        return $this;
    }

    public function getPremieresCountries(): array
    {
        return $this->premieresCountries ?? [];
    }

    public function setPremieresCountries(array $premieresCountries): self
    {
        $this->premieresCountries = $premieresCountries ?: null;

        return $this;
    }

    public function getIcsToken(): ?string
    {
        return $this->icsToken;
    }

    public function setIcsToken(?string $icsToken): self
    {
        $this->icsToken = $icsToken;

        return $this;
    }

    public function getIcsNotificationsOnly(): bool
    {
        return $this->icsNotificationsOnly;
    }

    public function setIcsNotificationsOnly(bool $icsNotificationsOnly): self
    {
        $this->icsNotificationsOnly = $icsNotificationsOnly;

        return $this;
    }

    /**
     * Get the value of discordWebhookUrl
     */
    public function getDiscordWebhookUrl(): ?string
    {
        return $this->discordWebhookUrl;
    }

    /**
     * Set the value of discordWebhookUrl
     *
     * @return  self
     */
    public function setDiscordWebhookUrl(?string $discordWebhookUrl): self
    {
        $this->discordWebhookUrl = $discordWebhookUrl;

        return $this;
    }

    public function getTelegramChatId(): ?string
    {
        return $this->telegramChatId;
    }

    public function setTelegramChatId(?string $telegramChatId): self
    {
        $this->telegramChatId = $telegramChatId;

        return $this;
    }
}
