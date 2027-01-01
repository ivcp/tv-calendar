<?php

declare(strict_types=1);

namespace App\Services;

use App\Config;
use App\Contracts\UserInterface;
use App\Entity\User;
use App\Exception\UnverifiedUserException;
use App\Exception\ValidationException;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManager;
use RuntimeException;

class IcsFeedService
{
    private const TOKEN_BYTES = 24;
    private const TOKEN_ATTEMPTS = 5;

    public function __construct(
        private readonly EntityManager $entityManager,
        private readonly Config $config,
        private readonly EntitlementService $entitlementService,
        private readonly ShowPageService $showPageService,
        private readonly ShowService $showService,
        private readonly IcsCalendarRenderer $renderer,
    ) {}

    public function canUse(?UserInterface $user): bool
    {
        return $user !== null && $this->entitlementService->isPro($user);
    }

    public function generateToken(User $user): string
    {
        $this->assertCanUse($user);
        $this->assertVerified($user);

        $token = $this->generateUniqueToken();
        $user->setIcsToken($token);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $token;
    }

    public function resetToken(User $user): string
    {
        return $this->generateToken($user);
    }

    public function disable(User $user): void
    {
        $this->assertCanUse($user);

        $user->setIcsToken(null);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    public function setNotificationsOnly(User $user, bool $notificationsOnly): void
    {
        $this->assertCanUse($user);

        $user->setIcsNotificationsOnly($notificationsOnly);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    public function findUserByToken(string $token): ?User
    {
        if ($token === '') {
            return null;
        }

        return $this->entityManager->getRepository(User::class)->findOneBy(['icsToken' => $token]);
    }

    public function pastDays(): int
    {
        return max(0, (int) $this->config->get('ics.past_days', 7));
    }

    public function futureDays(): int
    {
        return max(0, (int) $this->config->get('ics.future_days', 90));
    }

    public function getFeedUrl(User $user): ?string
    {
        $token = $user->getIcsToken();
        if ($token === null || $token === '') {
            return null;
        }

        return rtrim((string) $this->config->get('app_url', ''), '/') . '/ics/' . $token . '.ics';
    }

    /**
     * Returns the rendered calendar, or null when the user is not Pro.
     */
    public function buildFeed(User $user, ?DateTimeImmutable $now = null): ?string
    {
        if (! $this->canUse($user)) {
            return null;
        }

        $episodes = $this->getEpisodes($user, $now);
        $appUrl = (string) $this->config->get('app_url', '');
        $host = parse_url($appUrl, PHP_URL_HOST);
        $host = is_string($host) ? $host : '';

        return $this->renderer->render($episodes, $host, $appUrl);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getEpisodes(User $user, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));

        $pastDays = $this->pastDays();
        $futureDays = $this->futureDays();
        $maxEvents = max(1, (int) $this->config->get('ics.max_events', 2000));

        $from = $now->modify(sprintf('-%d days', $pastDays));
        $to = $now->modify(sprintf('+%d days', $futureDays));

        $sql = 'SELECT e.tv_maze_episode_id, e.name, e.season, e.number, e.summary,
                    e.type, e.airstamp, e.runtime, e.updated_at,
                    s.id AS show_id, s.name AS show_name, s.runtime AS show_runtime,
                    s.network_name, s.web_channel_name
                FROM users_shows us
                INNER JOIN shows s ON s.id = us.show_id
                INNER JOIN episodes e ON e.show_id = s.id
                WHERE us.user_id = ?
                    AND e.airstamp IS NOT NULL
                    AND e.airstamp BETWEEN ?::timestamptz AND ?::timestamptz';

        $parameters = [
            $user->getId(),
            $from->format(DATE_ATOM),
            $to->format(DATE_ATOM),
        ];
        $types = [
            ParameterType::INTEGER,
            ParameterType::STRING,
            ParameterType::STRING,
        ];

        if ($user->getIcsNotificationsOnly()) {
            $sql .= ' AND us.notifications_enabled = true';
        }

        $sql .= ' ORDER BY e.airstamp ASC, s.id ASC, e.id ASC LIMIT ?';
        $parameters[] = $maxEvents;
        $types[] = ParameterType::INTEGER;

        $rows = $this->entityManager
            ->getConnection()
            ->executeQuery($sql, $parameters, $types)
            ->fetchAllAssociative();

        return array_map(function (array $row): array {
            $row['tv_maze_episode_id'] = (int) $row['tv_maze_episode_id'];
            $row['season'] = $row['season'] !== null ? (int) $row['season'] : null;
            $row['number'] = $row['number'] !== null ? (int) $row['number'] : null;
            $row['runtime'] = $row['runtime'] !== null ? (int) $row['runtime'] : null;
            $row['show_id'] = (int) $row['show_id'];
            $row['show_runtime'] = $row['show_runtime'] !== null ? (int) $row['show_runtime'] : null;
            $row['summary'] = $this->showPageService->plainText(
                is_string($row['summary'] ?? null) ? $row['summary'] : null
            );
            $row['show_slug'] = $this->showService->slugify((string) ($row['show_name'] ?? ''));

            return $row;
        }, $rows);
    }

    private function assertCanUse(User $user): void
    {
        if (! $this->canUse($user)) {
            throw new ValidationException([
                'ics' => ['Calendar feed is a Pro feature.'],
            ]);
        }
    }

    private function assertVerified(User $user): void
    {
        if ($user->getVerifiedAt() === null) {
            throw new UnverifiedUserException();
        }
    }

    private function generateUniqueToken(): string
    {
        $repository = $this->entityManager->getRepository(User::class);

        for ($attempt = 0; $attempt < self::TOKEN_ATTEMPTS; $attempt++) {
            $token = rtrim(strtr(base64_encode(random_bytes(self::TOKEN_BYTES)), '+/', '-_'), '=');
            if (! $repository->findOneBy(['icsToken' => $token])) {
                return $token;
            }
        }

        throw new RuntimeException('Unable to generate a unique calendar feed token.');
    }
}
