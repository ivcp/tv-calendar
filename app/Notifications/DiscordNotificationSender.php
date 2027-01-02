<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Config;
use App\DataObjects\NotificationMessage;
use App\Exception\NotificationFailedException;
use App\Exception\RetryableNotificationException;
use App\Services\DiscordWebhookUrlValidator;
use App\Services\UrlProtectionService;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;

class DiscordNotificationSender implements NotificationSenderInterface
{
    private const MAX_RETRY_AFTER_SECONDS = 3600;

    public function __construct(
        private readonly Client $client,
        private readonly Config $config
    ) {}

    public function send(NotificationMessage $content): void
    {
        $urlProtectionService = new UrlProtectionService($this->config->get('url_secret_key'));
        $url = $urlProtectionService->decrypt($content->address);

        // Re-validate at send time: the stored URL may predate this check
        if (! is_string($url) || ! DiscordWebhookUrlValidator::isValid($url)) {
            throw new NotificationFailedException('Refusing to send to an untrusted discord webhook url');
        }

        $message = <<<MESSAGE
        # $content->title\n
        $content->message 
        $content->showLink
        MESSAGE;

        try {
            $response = $this->client->post($url, [
                'headers' => ['Content-Type' => 'application/json'],
                'body' => json_encode(['content' => $message]),
                'allow_redirects' => false,
                'http_errors' => false,
                'timeout' => (float) $this->config->get('notifications.http_timeout_seconds', 10.0),
            ]);
        } catch (GuzzleException $e) {
            throw new RetryableNotificationException(
                'Failed sending discord webhook: ' . $e->getMessage(),
                null,
                $e
            );
        }

        $status = $response->getStatusCode();

        if ($status === 204) {
            return;
        }

        if ($status === 429) {
            throw new RetryableNotificationException(
                'Failed sending discord webhook: rate limited',
                $this->parseRetryAfter($response)
            );
        }

        if ($status >= 500) {
            throw new RetryableNotificationException(
                'Failed sending discord webhook: ' . $response->getReasonPhrase()
            );
        }

        throw new NotificationFailedException(
            'Failed sending discord webhook: ' . $response->getReasonPhrase()
        );
    }

    private function parseRetryAfter(ResponseInterface $response): ?int
    {
        $header = trim($response->getHeaderLine('Retry-After'));

        if ($header !== '' && is_numeric($header)) {
            return $this->clampRetryAfter((int) ceil((float) $header));
        }

        try {
            $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        if (! is_array($body) || ! isset($body['retry_after']) || ! is_numeric($body['retry_after'])) {
            return null;
        }

        return $this->clampRetryAfter((int) ceil((float) $body['retry_after']));
    }

    private function clampRetryAfter(int $seconds): int
    {
        return max(1, min($seconds, self::MAX_RETRY_AFTER_SECONDS));
    }
}
