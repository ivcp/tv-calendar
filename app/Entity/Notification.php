<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Traits\HasTimestamps;
use App\Enum\NotificationChannel;
use App\Enum\NotificationStatus;
use DateTime;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\HasLifecycleCallbacks;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Index;
use Doctrine\ORM\Mapping\Table;

#[Entity]
#[Table(name: 'notifications')]
#[Index(name: 'idx_notifications_status_next_attempt_at', columns: ['status', 'next_attempt_at'])]
#[Index(name: 'idx_notifications_status_claimed_at', columns: ['status', 'claimed_at'])]
#[HasLifecycleCallbacks]
class Notification
{
    use HasTimestamps;

    #[Id, Column(options: ['unsigned' => true]), GeneratedValue]
    private int $id;

    #[Column(type: Types::JSON)]
    private array $content;

    #[Column(type: Types::STRING, length: 20, enumType: NotificationChannel::class)]
    private NotificationChannel $channel;

    #[Column(name: 'scheduled_time')]
    private DateTime $scheduledTime;

    #[Column(
        type: Types::STRING,
        length: 20,
        enumType: NotificationStatus::class,
        options: ['default' => NotificationStatus::PENDING]
    )]
    private NotificationStatus $status = NotificationStatus::PENDING;

    #[Column(type: Types::SMALLINT, options: ['default' => 0])]
    private int $attempts = 0;

    #[Column(name: 'next_attempt_at', nullable: true)]
    private ?DateTime $nextAttemptAt = null;

    #[Column(name: 'claimed_at', nullable: true)]
    private ?DateTime $claimedAt = null;

    #[Column(name: 'last_error', type: Types::TEXT, nullable: true)]
    private ?string $lastError = null;

    public function getId(): int
    {
        return $this->id;
    }

    public function getContent(): array
    {
        return $this->content;
    }

    public function setContent(array $content): self
    {
        $this->content = $content;

        return $this;
    }

    public function getChannel(): NotificationChannel
    {
        return $this->channel;
    }

    public function setChannel(NotificationChannel $channel): self
    {
        $this->channel = $channel;

        return $this;
    }

    public function getScheduledTime(): DateTime
    {
        return $this->scheduledTime;
    }

    public function setScheduledTime(DateTime $scheduledTime): self
    {
        $this->scheduledTime = $scheduledTime;

        return $this;
    }

    public function getStatus(): NotificationStatus
    {
        return $this->status;
    }

    public function setStatus(NotificationStatus $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function setAttempts(int $attempts): self
    {
        $this->attempts = $attempts;

        return $this;
    }

    public function incrementAttempts(): self
    {
        $this->attempts += 1;

        return $this;
    }

    public function getNextAttemptAt(): ?DateTime
    {
        return $this->nextAttemptAt;
    }

    public function setNextAttemptAt(?DateTime $nextAttemptAt): self
    {
        $this->nextAttemptAt = $nextAttemptAt;

        return $this;
    }

    public function getClaimedAt(): ?DateTime
    {
        return $this->claimedAt;
    }

    public function setClaimedAt(?DateTime $claimedAt): self
    {
        $this->claimedAt = $claimedAt;

        return $this;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function setLastError(?string $lastError): self
    {
        $this->lastError = $lastError;

        return $this;
    }
}
