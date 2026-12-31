<?php

declare(strict_types=1);

namespace App\Services;

use App\Entity\SharedList;
use App\Entity\SharedListItem;
use App\Entity\Show;
use App\Entity\User;
use App\Enum\Limit;
use App\Exception\NotFoundException;
use App\Exception\UnverifiedUserException;
use App\Exception\ValidationException;
use DateTime;
use Doctrine\ORM\EntityManager;
use RuntimeException;

class SharedListService
{
    public const MAX_TITLE_LENGTH = 80;
    public const MAX_DESCRIPTION_LENGTH = 500;

    private const TOKEN_BYTES = 16;
    private const TOKEN_ATTEMPTS = 5;

    public function __construct(
        private readonly EntityManager $entityManager,
        private readonly EntitlementService $entitlementService,
    ) {}

    /**
     * @param array<int, int|string> $showIds
     */
    public function create(User $user, string $title, ?string $description, array $showIds): SharedList
    {
        $this->assertVerified($user);

        $maxLists = $this->entitlementService->limit($user, Limit::SharedLists);
        $listCount = $maxLists !== null ? $this->countForUser($user) : 0;
        if ($maxLists !== null && $listCount >= $maxLists) {
            $listsToDelete = $listCount - $maxLists + 1;

            throw new ValidationException([
                'lists' => [
                    'Free accounts can have up to ' . $maxLists . ' shared lists. '
                    . 'You have ' . $listCount . ', so delete ' . $listsToDelete . ' '
                    . ($listsToDelete === 1 ? 'list' : 'lists') . ' before creating a new one.',
                ],
            ]);
        }

        [$title, $description] = $this->normalizeDetails($title, $description);
        $shows = $this->resolveShows($this->normalizeShowIds($showIds));

        $list = new SharedList();
        $list->setUser($user);
        $list->setTitle($title);
        $list->setDescription($description);
        $list->setToken($this->generateUniqueToken());

        $this->entityManager->persist($list);

        foreach ($shows as $position => $show) {
            $item = new SharedListItem();
            $item->setList($list);
            $item->setShow($show);
            $item->setPosition($position);

            $this->entityManager->persist($item);
        }

        $this->entityManager->flush();

        return $list;
    }

    public function updateDetails(User $user, int $listId, string $title, ?string $description): SharedList
    {
        $this->assertVerified($user);
        $list = $this->getOwned($user, $listId);

        [$title, $description] = $this->normalizeDetails($title, $description);

        $list->setTitle($title);
        $list->setDescription($description);
        $this->entityManager->flush();

        return $list;
    }

    /**
     * @param array<int, int|string> $showIds
     */
    public function reorder(User $user, int $listId, array $showIds): SharedList
    {
        $this->assertVerified($user);
        $list = $this->getOwned($user, $listId);

        $ids = $this->normalizeShowIds($showIds, false);
        $itemsByShowId = [];
        foreach ($this->getItems($list) as $item) {
            $itemsByShowId[$item->getShow()->getId()] = $item;
        }

        $uniqueIds = array_unique($ids);
        $currentIds = array_keys($itemsByShowId);
        $sortedIds = $uniqueIds;
        $sortedCurrentIds = $currentIds;
        sort($sortedIds);
        sort($sortedCurrentIds);

        if (count($uniqueIds) !== count($ids) || $sortedIds !== $sortedCurrentIds) {
            throw new ValidationException([
                'shows' => ['The order must include every show in the list exactly once.'],
            ]);
        }

        foreach ($ids as $position => $showId) {
            $itemsByShowId[$showId]->setPosition($position);
        }
        $this->touch($list);

        $this->entityManager->flush();

        return $list;
    }

    public function addShow(User $user, int $listId, int $showId): SharedList
    {
        $this->assertVerified($user);
        $list = $this->getOwned($user, $listId);

        $show = $showId > 0 ? $this->entityManager->find(Show::class, $showId) : null;
        if (! $show) {
            throw new ValidationException(['shows' => ['The selected show does not exist.']]);
        }

        $existing = $this->entityManager
            ->getRepository(SharedListItem::class)
            ->findOneBy(['list' => $list, 'show' => $show]);
        if ($existing) {
            return $list;
        }

        $maxPosition = $this->entityManager->createQueryBuilder()
            ->select('MAX(i.position)')
            ->from(SharedListItem::class, 'i')
            ->where('i.list = :list')
            ->setParameter('list', $list)
            ->getQuery()
            ->getSingleScalarResult();

        $item = new SharedListItem();
        $item->setList($list);
        $item->setShow($show);
        $item->setPosition($maxPosition === null ? 0 : (int) $maxPosition + 1);

        $this->entityManager->persist($item);
        $this->touch($list);
        $this->entityManager->flush();

        return $list;
    }

    public function removeShow(User $user, int $listId, int $showId): SharedList
    {
        $this->assertVerified($user);
        $list = $this->getOwned($user, $listId);

        $items = $this->getItems($list);
        $found = false;
        foreach ($items as $item) {
            if ($item->getShow()->getId() === $showId) {
                $found = true;
                break;
            }
        }
        if (! $found) {
            throw new NotFoundException();
        }
        if (count($items) === 1) {
            throw new ValidationException(['shows' => ['A list must contain at least one show.']]);
        }

        $position = 0;
        foreach ($items as $item) {
            if ($item->getShow()->getId() === $showId) {
                $this->entityManager->remove($item);
                continue;
            }

            $item->setPosition($position);
            $position++;
        }
        $this->touch($list);

        $this->entityManager->flush();

        return $list;
    }

    public function delete(User $user, int $listId): void
    {
        $this->assertVerified($user);
        $list = $this->getOwned($user, $listId);

        $this->entityManager->remove($list);
        $this->entityManager->flush();
    }

    public function getOwned(User $user, int $listId): SharedList
    {
        $list = $this->entityManager->find(SharedList::class, $listId);

        if (! $list || $list->getUser()->getId() !== $user->getId()) {
            throw new NotFoundException();
        }

        return $list;
    }

    public function getOwnedByToken(User $user, string $token): SharedList
    {
        $list = $this->findByToken($token);

        if (! $list || $list->getUser()->getId() !== $user->getId()) {
            throw new NotFoundException();
        }

        return $list;
    }

    public function findByToken(string $token): ?SharedList
    {
        return $this->entityManager->getRepository(SharedList::class)->findOneBy(['token' => $token]);
    }

    /**
     * @return SharedList[]
     */
    public function getListsForUser(User $user): array
    {
        return $this->entityManager
            ->getRepository(SharedList::class)
            ->findBy(['user' => $user], ['createdAt' => 'DESC', 'id' => 'DESC']);
    }

    public function countForUser(User $user): int
    {
        return $this->entityManager->getRepository(SharedList::class)->count(['user' => $user]);
    }

    /**
     * @return SharedListItem[]
     */
    public function getItems(SharedList $list): array
    {
        return $this->entityManager
            ->getRepository(SharedListItem::class)
            ->findBy(['list' => $list], ['position' => 'ASC']);
    }

    public function countItems(SharedList $list): int
    {
        return $this->entityManager->getRepository(SharedListItem::class)->count(['list' => $list]);
    }

    private function touch(SharedList $list): void
    {
        // Marks the parent list dirty so the timestamp listener bumps updated_at
        // when only items were changed.
        $list->setUpdatedAt(new DateTime());
    }

    private function assertVerified(User $user): void
    {
        if ($user->getVerifiedAt() === null) {
            throw new UnverifiedUserException();
        }
    }

    /**
     * @return array{string, ?string}
     */
    private function normalizeDetails(string $title, ?string $description): array
    {
        $title = trim($title);
        if ($title === '') {
            throw new ValidationException(['title' => ['Title is required.']]);
        }
        if (mb_strlen($title) > self::MAX_TITLE_LENGTH) {
            throw new ValidationException([
                'title' => ['Title must be ' . self::MAX_TITLE_LENGTH . ' characters or less.'],
            ]);
        }

        $description = $description !== null ? trim($description) : null;
        if ($description === '') {
            $description = null;
        }
        if ($description !== null && mb_strlen($description) > self::MAX_DESCRIPTION_LENGTH) {
            throw new ValidationException([
                'description' => ['Description must be ' . self::MAX_DESCRIPTION_LENGTH . ' characters or less.'],
            ]);
        }

        return [$title, $description];
    }

    /**
     * @param array<int, int|string> $showIds
     * @return int[]
     */
    private function normalizeShowIds(array $showIds, bool $dedupe = true): array
    {
        $ids = [];
        foreach ($showIds as $showId) {
            if (is_int($showId)) {
                $id = $showId;
            } elseif (is_string($showId) && ctype_digit($showId)) {
                $id = (int) $showId;
            } else {
                throw new ValidationException(['shows' => ['Invalid show id.']]);
            }

            if ($id < 1) {
                throw new ValidationException(['shows' => ['Invalid show id.']]);
            }

            if (! $dedupe || ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        if ($ids === []) {
            throw new ValidationException(['shows' => ['Add at least one show.']]);
        }

        return $ids;
    }

    /**
     * @param int[] $showIds
     * @return Show[]
     */
    private function resolveShows(array $showIds): array
    {
        $shows = $this->entityManager->getRepository(Show::class)->findBy(['id' => $showIds]);
        $byId = [];
        foreach ($shows as $show) {
            $byId[$show->getId()] = $show;
        }

        $ordered = [];
        foreach ($showIds as $showId) {
            if (! isset($byId[$showId])) {
                throw new ValidationException(['shows' => ['One or more selected shows do not exist.']]);
            }
            $ordered[] = $byId[$showId];
        }

        return $ordered;
    }

    private function generateUniqueToken(): string
    {
        $repository = $this->entityManager->getRepository(SharedList::class);

        for ($attempt = 0; $attempt < self::TOKEN_ATTEMPTS; $attempt++) {
            $token = rtrim(strtr(base64_encode(random_bytes(self::TOKEN_BYTES)), '+/', '-_'), '=');
            if (! $repository->findOneBy(['token' => $token])) {
                return $token;
            }
        }

        throw new RuntimeException('Unable to generate a unique shared list token.');
    }
}
