<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Contracts\RequestValidatorFactoryInterface;
use App\Entity\SharedList;
use App\Entity\Show;
use App\Enum\Limit;
use App\Exception\NotFoundException;
use App\RequestValidators\CreateSharedListRequestValidator;
use App\RequestValidators\ReorderSharedListRequestValidator;
use App\RequestValidators\ShowRequestValidator;
use App\RequestValidators\UpdateSharedListRequestValidator;
use App\ResponseFormatter;
use App\Services\EntitlementService;
use App\Services\RequestService;
use App\Services\SharedListService;
use App\Services\ShowService;
use App\Services\UserShowsService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Views\Twig;

class SharedListController
{
    public function __construct(
        private readonly Twig $twig,
        private readonly RequestValidatorFactoryInterface $requestValidatorFactory,
        private readonly SharedListService $sharedListService,
        private readonly UserShowsService $userShowsService,
        private readonly ShowService $showService,
        private readonly RequestService $requestService,
        private readonly ResponseFormatter $responseFormatter,
        private readonly EntitlementService $entitlementService,
    ) {}

    public function show(Request $request, Response $response, array $args): Response
    {
        $list = $this->sharedListService->findByToken((string) $args['token']);
        if (! $list) {
            throw new NotFoundException();
        }

        $items = array_map(function ($item): array {
            $show = $item->getShow();

            return [
                'id' => $show->getId(),
                'name' => $show->getName(),
                'slug' => $this->showService->slugify($show->getName()),
                'imageMedium' => $show->getImageMedium(),
            ];
        }, $this->sharedListService->getItems($list));

        $user = $request->getAttribute('user');
        $isOwner = $user !== null && $list->getUser()->getId() === $user->getId();
        $isLoggedIn = $user !== null;
        $wasUpdated = $list->getUpdatedAt()->getTimestamp() > $list->getCreatedAt()->getTimestamp();

        $followedShowIds = [];
        if ($isLoggedIn && ! $isOwner) {
            $followedShowIds = array_map(
                fn ($userShow) => $userShow->getShow()->getId(),
                $this->userShowsService->get($user)
            );
        }
        $itemShowIds = array_column($items, 'id');
        $allFollowed = $isLoggedIn && ! $isOwner
            && count($itemShowIds) > 0
            && array_diff($itemShowIds, $followedShowIds) === [];

        $response = $response
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('Referrer-Policy', 'no-referrer')
            ->withHeader('X-Robots-Tag', 'noindex, nofollow');

        return $this->twig->render($response, 'sharedlist/public.twig', [
            'list' => [
                'title' => $list->getTitle(),
                'description' => $list->getDescription(),
                'token' => $list->getToken(),
                'showCount' => count($items),
                'dateLabel' => $wasUpdated ? 'Updated' : 'Created',
                'date' => $wasUpdated ? $list->getUpdatedAt() : $list->getCreatedAt(),
            ],
            'items' => $items,
            'isOwner' => $isOwner,
            'isLoggedIn' => $isLoggedIn,
            'followedShowIds' => $followedShowIds,
            'allFollowed' => $allFollowed,
        ]);
    }

    public function import(Request $request, Response $response, array $args): Response
    {
        $list = $this->sharedListService->findByToken((string) $args['token']);
        if (! $list) {
            throw new NotFoundException();
        }

        $user = $request->getAttribute('user');
        $showIds = array_map(
            fn ($item) => $item->getShow()->getId(),
            $this->sharedListService->getItems($list)
        );
        $followedIds = array_map(
            fn ($userShow) => $userShow->getShow()->getId(),
            $this->userShowsService->get($user)
        );
        $toAdd = array_values(array_diff($showIds, $followedIds));
        $this->userShowsService->addMultipleShows($toAdd, $user);

        $added = count($toAdd);
        if ($added === 0) {
            $message = 'All shows are on your list';
        } elseif ($added === 1) {
            $message = '1 show added to your shows';
        } else {
            $message = $added . ' shows added to your shows';
        }

        return $this->responseFormatter->asJSON($response, 200, [
            'msg' => $message,
            'added' => $added,
            'showIds' => $showIds,
        ]);
    }

    public function index(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        $lists = array_map(function (SharedList $list): array {
            $wasUpdated = $list->getUpdatedAt()->getTimestamp() > $list->getCreatedAt()->getTimestamp();

            return [
                'title' => $list->getTitle(),
                'description' => $list->getDescription(),
                'token' => $list->getToken(),
                'showCount' => $this->sharedListService->countItems($list),
                'dateLabel' => $wasUpdated ? 'Updated' : 'Created',
                'date' => $wasUpdated ? $list->getUpdatedAt() : $list->getCreatedAt(),
            ];
        }, $this->sharedListService->getListsForUser($user));

        return $this->twig->render($response, 'sharedlist/index.twig', [
            'lists' => $lists,
            'maxLists' => $this->entitlementService->limit($user, Limit::SharedLists),
        ]);
    }

    public function createView(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        $followed = $this->userShowsService->getShowsLastAddedFirst($user);
        $old = $this->flashedOldData();

        $followedIds = array_map(fn (Show $show) => $show->getId(), $followed);
        $checkedIds = null;
        if ($old !== null) {
            $checkedIds = array_map(
                'intval',
                array_values(array_filter(
                    is_array($old['shows'] ?? null) ? $old['shows'] : [],
                    'is_numeric'
                ))
            );
        }

        $followedRows = array_map(fn (Show $show) => $this->showRow(
            $show,
            $checkedIds === null || in_array($show->getId(), $checkedIds, true)
        ), $followed);

        $extraRows = [];
        if ($checkedIds !== null) {
            foreach ($checkedIds as $showId) {
                if (in_array($showId, $followedIds, true) || in_array($showId, array_column($extraRows, 'id'), true)) {
                    continue;
                }
                $show = $this->showService->getById($showId);
                if ($show) {
                    $extraRows[] = $this->showRow($show, true);
                }
            }
        }

        return $this->twig->render($response, 'sharedlist/create.twig', [
            'followedShows' => $followedRows,
            'extraShows' => $extraRows,
            'formOld' => $old ?? [],
            'maxLists' => $this->entitlementService->limit($user, Limit::SharedLists),
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $params = $this->requestValidatorFactory
            ->make(CreateSharedListRequestValidator::class)
            ->validate($request->getParsedBody());

        $description = $params['description'] ?? null;
        $list = $this->sharedListService->create(
            $request->getAttribute('user'),
            (string) $params['title'],
            is_string($description) ? $description : null,
            is_array($params['shows']) ? $params['shows'] : []
        );

        return $response
            ->withHeader('Location', '/lists/' . $list->getToken() . '/edit?created=1')
            ->withStatus(302);
    }

    public function editView(Request $request, Response $response, array $args): Response
    {
        $user = $request->getAttribute('user');
        $list = $this->sharedListService->getOwnedByToken($user, (string) $args['token']);
        $query = $request->getQueryParams();

        $items = array_map(function ($item): array {
            $show = $item->getShow();

            return [
                'id' => $show->getId(),
                'name' => $show->getName(),
                'slug' => $this->showService->slugify($show->getName()),
                'imageMedium' => $show->getImageMedium(),
            ];
        }, $this->sharedListService->getItems($list));

        return $this->twig->render($response, 'sharedlist/edit.twig', [
            'list' => [
                'title' => $list->getTitle(),
                'description' => $list->getDescription(),
                'token' => $list->getToken(),
            ],
            'items' => $items,
            'formOld' => $this->flashedOldData() ?? [],
            'created' => ($query['created'] ?? null) === '1',
            'saved' => ($query['saved'] ?? null) === '1',
        ]);
    }

    public function update(Request $request, Response $response, array $args): Response
    {
        $params = $this->requestValidatorFactory
            ->make(UpdateSharedListRequestValidator::class)
            ->validate($request->getParsedBody());

        $user = $request->getAttribute('user');
        $owned = $this->sharedListService->getOwnedByToken($user, (string) $args['token']);
        $description = $params['description'] ?? null;
        $list = $this->sharedListService->updateDetails(
            $user,
            $owned->getId(),
            (string) $params['title'],
            is_string($description) ? $description : null
        );

        if ($this->requestService->isXhr($request)) {
            return $this->responseFormatter->asJSONMessage($response, 200, 'list saved');
        }

        return $response
            ->withHeader('Location', '/lists/' . $list->getToken() . '/edit?saved=1')
            ->withStatus(302);
    }

    public function reorder(Request $request, Response $response, array $args): Response
    {
        $params = $this->requestValidatorFactory
            ->make(ReorderSharedListRequestValidator::class)
            ->validate($request->getParsedBody());

        $user = $request->getAttribute('user');
        $list = $this->sharedListService->getOwnedByToken($user, (string) $args['token']);
        $this->sharedListService->reorder(
            $user,
            $list->getId(),
            is_array($params['shows']) ? $params['shows'] : []
        );

        return $this->responseFormatter->asJSONMessage($response, 200, 'order saved');
    }

    public function addShow(Request $request, Response $response, array $args): Response
    {
        $params = $this->requestValidatorFactory
            ->make(ShowRequestValidator::class)
            ->validate($request->getParsedBody());

        $showId = (int) $params['showId'];
        $user = $request->getAttribute('user');
        $list = $this->sharedListService->getOwnedByToken($user, (string) $args['token']);
        $this->sharedListService->addShow(
            $user,
            $list->getId(),
            $showId
        );

        $show = $this->showService->getById($showId);
        if (! $show) {
            return $this->responseFormatter->asJSONMessage($response, 200, 'show added');
        }

        return $this->responseFormatter->asJSON($response, 200, [
            'msg' => $show->getName() . ' added',
            'show' => [
                'id' => $show->getId(),
                'name' => $show->getName(),
                'slug' => $this->showService->slugify($show->getName()),
                'imageMedium' => $show->getImageMedium(),
            ],
        ]);
    }

    public function removeShow(Request $request, Response $response, array $args): Response
    {
        $params = $this->requestValidatorFactory
            ->make(ShowRequestValidator::class)
            ->validate($args);

        $user = $request->getAttribute('user');
        $list = $this->sharedListService->getOwnedByToken($user, (string) $args['token']);
        $this->sharedListService->removeShow(
            $user,
            $list->getId(),
            (int) $params['showId']
        );

        return $this->responseFormatter->asJSONMessage($response, 200, 'show removed');
    }

    public function delete(Request $request, Response $response, array $args): Response
    {
        $user = $request->getAttribute('user');
        $list = $this->sharedListService->getOwnedByToken($user, (string) $args['token']);
        $this->sharedListService->delete(
            $user,
            $list->getId()
        );

        if ($this->requestService->isXhr($request)) {
            return $this->responseFormatter->asJSONMessage($response, 200, 'list deleted');
        }

        return $response->withHeader('Location', '/lists')->withStatus(302);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function flashedOldData(): ?array
    {
        $globals = $this->twig->getEnvironment()->getGlobals();
        $old = $globals['old'] ?? null;

        return is_array($old) ? $old : null;
    }

    /**
     * @return array{id: int, name: string, slug: string, imageMedium: ?string, checked: bool}
     */
    private function showRow(Show $show, bool $checked): array
    {
        return [
            'id' => $show->getId(),
            'name' => $show->getName(),
            'slug' => $this->showService->slugify($show->getName()),
            'imageMedium' => $show->getImageMedium(),
            'checked' => $checked,
        ];
    }
}
