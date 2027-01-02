<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Config;
use App\DataObjects\NotificationMessage;
use App\Exception\NotificationFailedException;
use App\Exception\RetryableNotificationException;
use App\Services\TelegramChatIdValidator;
use GuzzleHttp\Client;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Http\Message\ResponseInterface;

class TelegramNotificationSender implements NotificationSenderInterface
{
    private const MAX_MESSAGE_LENGTH = 4096;
    private const MAX_RETRY_AFTER_SECONDS = 3600;

    public function __construct(
        private readonly Client $client,
        private readonly Config $config
    ) {}

    public function send(NotificationMessage $content): void
    {
        $this->sendAsync($content)->wait();
    }

    public function sendAsync(NotificationMessage $content): PromiseInterface
    {
        $token = $this->resolveBotToken();
        $chatId = $this->resolveChatId($content);
        $text = mb_substr($this->formatMessage($content), 0, self::MAX_MESSAGE_LENGTH, 'UTF-8');
        $url = 'https://api.telegram.org/bot' . $token . '/sendMessage';

        return $this->client->postAsync($url, [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => json_encode(
                [
                    'chat_id' => $chatId,
                    'text' => $text,
                ],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            ),
            'allow_redirects' => false,
            'http_errors' => false,
            'timeout' => (float) $this->config->get('notifications.http_timeout_seconds', 10.0),
        ])->then(
            function (ResponseInterface $response) use ($token): void {
                $this->checkResponse($response, $token);
            },
            function (mixed $reason) use ($token): never {
                if ($reason instanceof NotificationFailedException) {
                    throw $reason;
                }

                $message = $reason instanceof \Throwable
                    ? str_replace($token, '[redacted]', $reason->getMessage())
                    : 'unknown transport error';

                throw new RetryableNotificationException(
                    'Failed sending telegram message: ' . $message
                );
            }
        );
    }

    public function rateLimitKey(NotificationMessage $content): string
    {
        return hash('sha256', $this->resolveChatId($content));
    }

    private function resolveBotToken(): string
    {
        $token = trim((string) $this->config->get('telegram.bot_token', ''));

        if ($token === '') {
            throw new NotificationFailedException('Telegram notifications are not configured');
        }

        return $token;
    }

    private function resolveChatId(NotificationMessage $content): string
    {
        $chatId = TelegramChatIdValidator::normalize($content->address);

        if ($chatId === null) {
            throw new NotificationFailedException('Invalid telegram chat id');
        }

        return $chatId;
    }

    private function formatMessage(NotificationMessage $content): string
    {
        return $content->title . "\n\n" . $content->message . "\n\n" . $content->showLink;
    }

    private function checkResponse(ResponseInterface $response, string $token): void
    {
        $status = $response->getStatusCode();

        try {
            $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $body = null;
        }

        if ($status === 200 && is_array($body) && ($body['ok'] ?? false) === true) {
            return;
        }

        $description = is_array($body) && isset($body['description'])
            ? (string) $body['description']
            : $response->getReasonPhrase();
        $description = str_replace($token, '[redacted]', $description);

        if ($status === 429) {
            throw new RetryableNotificationException(
                'Failed sending telegram message: ' . $description,
                $this->parseRetryAfter($response, is_array($body) ? $body : null)
            );
        }

        if ($status >= 500) {
            throw new RetryableNotificationException(
                'Failed sending telegram message: ' . $description
            );
        }

        throw new NotificationFailedException(
            'Failed sending telegram message: ' . $description
        );
    }

    private function parseRetryAfter(ResponseInterface $response, ?array $body): ?int
    {
        $header = trim($response->getHeaderLine('Retry-After'));

        if ($header !== '' && is_numeric($header)) {
            return $this->clampRetryAfter((int) ceil((float) $header));
        }

        $parameters = $body['parameters'] ?? null;

        if (! is_array($parameters) || ! isset($parameters['retry_after']) || ! is_numeric($parameters['retry_after'])) {
            return null;
        }

        return $this->clampRetryAfter((int) ceil((float) $parameters['retry_after']));
    }

    private function clampRetryAfter(int $seconds): int
    {
        return max(1, min($seconds, self::MAX_RETRY_AFTER_SECONDS));
    }
}
