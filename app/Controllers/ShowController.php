<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Contracts\RequestValidatorFactoryInterface;
use App\DataObjects\EpisodeInfoData;
use App\DataObjects\ShowCardData;
use App\Exception\NotFoundException;
use App\Exception\ShowNotInListException;
use App\RequestValidators\DiscoverRequestValidator;
use App\RequestValidators\GetShowRequestValidator;
use App\RequestValidators\SearchShowRequestValidator;
use App\RequestValidators\ShowListRequestValidator;
use App\RequestValidators\ShowRequestValidator;
use App\RequestValidators\UpdateShowRequestValidator;
use App\ResponseFormatter;
use App\Services\PaginationService;
use App\Services\RequestService;
use App\Services\ShowPageService;
use App\Services\ShowService;
use App\Services\UserShowsService;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use Slim\Views\Twig;

class ShowController
{
    public function __construct(
        private readonly Twig $twig,
        private readonly ShowService $showService,
        private readonly PaginationService $paginationService,
        private readonly RequestValidatorFactoryInterface $requestValidatorFactory,
        private readonly ResponseFormatter $responseFormatter,
        private readonly UserShowsService $userShowsService,
        private readonly RequestService $requestService,
        private readonly ShowPageService $showPageService,
    ) {}

    public function index(Request $request, Response $response): Response
    {

        $params = $this->requestValidatorFactory
            ->make(ShowListRequestValidator::class)
            ->validate($request->getQueryParams());


        $user = $request->getAttribute('user');

        if (!$user) {
            $params['shows'] = array_values(array_filter(
                is_array($params['shows'] ?? null) ? $params['shows'] : [],
                'is_numeric'
            ));

            if ($params['shows'] === []) {
                $payload = [
                    'shows' => [],
                    'pagination' => ['page' => 1, 'totalPages' => 1, 'showCount' => 0],
                ];

                return $this->requestService->isXhr($request)
                    ? $this->responseFormatter->asJSON($response, 200, $payload)
                    : $this->twig->render($response, 'showlist/index.twig', $payload);
            }
        }

        $showList = $this->paginationService->showlist($params, $user);

        $shows = array_map(fn($show) => new ShowCardData(
            id: $show->getId(),
            name: $show->getName(),
            imageMedium: $show->getImageMedium(),
            slug: $this->showService->slugify($show->getName())
        ), $showList->getShows());

        if ($this->requestService->isXhr($request) && !$user) {
            return $this->responseFormatter->asJSON(
                $response,
                200,
                [
                    'shows' => $shows,
                    'pagination' => $showList->getPagination(),
                ]
            );
        }

        if ($this->requestService->isXhr($request) && $user) {
            return $this->responseFormatter->asJSON(
                $response,
                200,
                [
                    'shows' => $shows,
                    'pagination' => $showList->getPagination(),
                ]
            );
        }

        return $this->twig->render(
            $response,
            'showlist/index.twig',
            [
                'shows' => $shows,
                'pagination' => $showList->getPagination(),
            ]
        );
    }

    public function get(Request $request, Response $response, array $args): Response
    {
        $params = $this->requestValidatorFactory
            ->make(GetShowRequestValidator::class)
            ->validate($args);

        $showId = (int) $params['showId'];
        $slug = $params['slug'] ?? null;

        try {
            $show = $this->showService->getById($showId);
        } catch (DriverException $e) {
            throw new NotFoundException();
        }
        if (! $show) {
            throw new NotFoundException();
        }

        $correctedSlug = $this->showService->slugify($show->getName());

        if ($slug !== $correctedSlug) {
            return $response
                ->withHeader('Location', "/shows/{$show->getId()}-{$correctedSlug}")
                ->withStatus(301);
        }


        $user = $request->getAttribute('user');
        $userShows = [];
        $notificationsEnabled = false;
        if ($user) {
            $shows = $this->userShowsService->get($user);
            $userShows = array_map(fn($us) => $us->getShow()->getId(), $shows);
            $savedShow = array_find($shows, fn($us) => $us->getShow()->getId() === $showId);
            if ($savedShow) {
                $notificationsEnabled = $savedShow->getNotificationsEnabled();
            }
        }

        $episodes = $show->getEpisodes()->map(fn($episode) => new EpisodeInfoData(
            id: $episode->getId(),
            showId: $show->getId(),
            showName: $show->getName(),
            showSlug: $correctedSlug,
            episodeName: $episode->getName(),
            seasonNumber: $episode->getSeason(),
            episodeNumber: $episode->getNumber(),
            episodeSummary: $this->showPageService->plainText($episode->getSummary()),
            type: $episode->getType(),
            airstamp: $episode->getAirstamp()?->format(DATE_ATOM),
            image: $episode->getImageMedium(),
            networkName: $show->getNetworkName(),
            webChannelName: $show->getWebChannelName(),
            runtime: $episode->getRuntime()
        ))->toArray();

        $summary = $this->showPageService->plainText($show->getSummary());
        $nextAndLast = $this->showPageService->nextAndLast($episodes, new DateTimeImmutable());
        $seasons = $this->showPageService->seasons($episodes);

        $episodeCount = count(array_filter(
            $episodes,
            fn(EpisodeInfoData $episode): bool => $episode->type === 'regular'
        ));
        $seo = $this->showPageService->seo(
            $show,
            $summary,
            $episodes,
            $seasons
        );
        $jsonLd = $this->showPageService->jsonLd(
            $show,
            $correctedSlug,
            $summary,
            $seasons,
            $episodeCount
        );

        return $this->twig->render(
            $response,
            'show/index.twig',
            [
                'show' =>   $show,
                'userShows' => $userShows,
                'episodes' => $episodes,
                'showSummary' => $summary,
                'years' => $this->showPageService->years($show),
                'seasons' => $seasons,
                'currentSeason' => $this->showPageService->currentSeason(
                    $seasons,
                    $nextAndLast['next'],
                    $nextAndLast['last']
                ),
                'nextEpisode' => $nextAndLast['next'],
                'lastEpisode' => $nextAndLast['last'],
                'seo' => $seo,
                'jsonLd' => $jsonLd,
                'page_title' => $seo['title'],
                'page_meta_desc' => $seo['description'],
                'notificationsAvailable' => $user !== null
                    && (
                        $user->getNtfyTopic() !== null
                        || $user->getDiscordWebhookUrl() !== null
                        || $user->getTelegramChatId() !== null
                    ),
                'notificationsEnabled' => $notificationsEnabled,
                'page_robots' => $this->showService->isThinShow($show) ? 'noindex, follow' : null,
            ]
        );
    }

    public function discover(Request $request, Response $response): Response
    {
        $params = $this->requestValidatorFactory
            ->make(DiscoverRequestValidator::class)
            ->validate($request->getQueryParams());

        $discover = $this->paginationService->discover($params);


        $user = $request->getAttribute('user');
        $userShows = [];
        if ($user) {
            $shows = $this->userShowsService->get($user);
            $userShows = array_map(fn($us) => $us->getShow()->getId(), $shows);
        }

        $shows = array_map(fn($show) => new ShowCardData(
            id: $show->getId(),
            name: $show->getName(),
            imageMedium: $show->getImageMedium(),
            slug: $this->showService->slugify($show->getName())
        ), $discover->getShows());

        $pagination = $discover->getPagination();

        return $this->twig->render(
            $response,
            'discover/index.twig',
            [
                'shows' =>   $shows,
                'pagination' => $pagination,
                'userShows' => $userShows,
                'page_robots' => $pagination['page'] >= 2 ? 'noindex, follow' : null,
            ]
        );
    }

    public function store(Request $request, Response $response): Response
    {
        $params = $this->requestValidatorFactory
            ->make(ShowRequestValidator::class)
            ->validate($request->getParsedBody());


        $showId = (int) $params['showId'];

        $show = $this->showService->getById($showId);
        if (! $show) {
            return $this->responseFormatter->asJSONMessage(
                $response,
                404,
                "show with id $showId does not exist"
            );
        }

        $user = $request->getAttribute('user');
        try {
            $this->userShowsService->add($show, $user);
        } catch (UniqueConstraintViolationException $e) {
            return $this->responseFormatter->asJSONMessage($response, 400, "show already added");
        }

        return $this->responseFormatter->asJSONMessage($response, 200, $show->getName() . ' added');
    }

    public function update(Request $request, Response $response, array $args): Response
    {

        $args = $this->requestValidatorFactory
            ->make(ShowRequestValidator::class)
            ->validate($args);

        $params = $this->requestValidatorFactory
            ->make(UpdateShowRequestValidator::class)
            ->validate($request->getParsedBody());

        $showId = (int) $args['showId'];
        $notificationsEnabled = $params['notificationsEnabled'];

        $show = $this->showService->getById($showId);
        if (! $show) {
            return $this->responseFormatter->asJSONMessage(
                $response,
                404,
                "show with id $showId does not exist"
            );
        }

        $user = $request->getAttribute('user');
        try {
            $this->userShowsService->changeNotificationEnabled(
                $show,
                $user,
                $notificationsEnabled
            );
        } catch (ShowNotInListException $e) {
            return $this->responseFormatter->asJSONMessage($response, 400, "bad request");
        }


        $message =  $notificationsEnabled ? 'enabled' : 'disabled';

        return $this->responseFormatter->asJSONMessage(
            $response,
            200,
            'notifications ' . $message
        );
    }

    public function delete(Request $request, Response $response, array $args): Response
    {
        $args = $this->requestValidatorFactory
            ->make(ShowRequestValidator::class)
            ->validate($args);

        $showId = (int) $args['showId'];
        $show = $this->showService->getById($showId);

        if (! $show) {
            return $this->responseFormatter->asJSONMessage(
                $response,
                404,
                "show with id $showId does not exist"
            );
        }

        $user = $request->getAttribute('user');
        try {
            $this->userShowsService->delete($show, $user);
        } catch (ShowNotInListException $e) {
            return $this->responseFormatter->asJSONMessage($response, 400, "show not in your list");
        }

        return $this->responseFormatter->asJSONMessage($response, 200, $show->getName() . ' removed from your list');
    }

    public function search(Request $request, Response $response): Response
    {

        $params = $this->requestValidatorFactory
            ->make(SearchShowRequestValidator::class)
            ->validate($request->getQueryParams());

        $result = $this->paginationService->search($params);

        return $this->responseFormatter->asJSON(
            $response,
            200,
            [
                'result' => $result->getShows(),
                'pagination' => $result->getPagination()
            ]
        );
    }
}
