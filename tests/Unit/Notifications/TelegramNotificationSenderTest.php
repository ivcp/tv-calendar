<?php

declare(strict_types=1);

namespace Tests\Unit\Notifications;

use App\Config;
use App\DataObjects\NotificationMessage;
use App\Exception\NotificationFailedException;
use App\Exception\RetryableNotificationException;
use App\Notifications\TelegramNotificationSender;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class TelegramNotificationSenderTest extends TestCase
{
    private const TOKEN = '123456:SECRET_BOT_TOKEN';

    private array $history = [];

    private function makeSender(array $responses, array $config = []): TelegramNotificationSender
    {
        $this->history = [];

        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        $config = new Config($config + [
            'telegram' => ['bot_token' => self::TOKEN],
            'notifications' => ['http_timeout_seconds' => 10.0],
        ]);

        return new TelegramNotificationSender(new Client(['handler' => $stack]), $config);
    }

    private function message(string $chatId = '123456789', string $message = 'message'): NotificationMessage
    {
        return new NotificationMessage($chatId, 'title', $message, 'https://example.com/shows/1');
    }

    public function testSendsMessageToTelegramBotApi(): void
    {
        $sender = $this->makeSender([
            new Response(200, ['Content-Type' => 'application/json'], '{"ok":true,"result":{}}'),
        ]);

        $sender->send($this->message(' 123456789 '));

        $this->assertCount(1, $this->history);
        $request = $this->history[0]['request'];
        $this->assertSame(
            'https://api.telegram.org/bot' . self::TOKEN . '/sendMessage',
            (string) $request->getUri()
        );
        $this->assertFalse($this->history[0]['options']['allow_redirects']);
        $this->assertFalse($this->history[0]['options']['http_errors']);
        $this->assertSame(10.0, $this->history[0]['options']['timeout']);

        $body = json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('123456789', $body['chat_id']);
        $this->assertSame('title', strtok($body['text'], "\n"));
        $this->assertStringContainsString('https://example.com/shows/1', $body['text']);
    }

    public function testTruncatesMessageToTelegramLimit(): void
    {
        $sender = $this->makeSender([
            new Response(200, [], '{"ok":true,"result":{}}'),
        ]);

        $sender->send($this->message(message: str_repeat('a', 5000)));

        $body = json_decode((string) $this->history[0]['request']->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(4096, mb_strlen($body['text']));
    }

    public function testClassifiesRateLimitUsingBodyRetryAfter(): void
    {
        $sender = $this->makeSender([
            new Response(429, [], json_encode([
                'ok' => false,
                'error_code' => 429,
                'description' => 'Too Many Requests: retry after 5',
                'parameters' => ['retry_after' => 5],
            ], JSON_THROW_ON_ERROR)),
        ]);

        try {
            $sender->send($this->message());
            $this->fail('Expected RetryableNotificationException');
        } catch (RetryableNotificationException $e) {
            $this->assertSame(5, $e->retryAfterSeconds);
        }
    }

    public function testClassifiesServerErrorsAsRetryable(): void
    {
        $sender = $this->makeSender([new Response(500, [], '{"ok":false}')]);

        $this->expectException(RetryableNotificationException::class);
        $sender->send($this->message());
    }

    public function testClassifiesClientErrorsAsPermanent(): void
    {
        $sender = $this->makeSender([
            new Response(400, [], '{"ok":false,"error_code":400,"description":"Bad Request: chat not found"}'),
        ]);

        try {
            $sender->send($this->message());
            $this->fail('Expected NotificationFailedException');
        } catch (NotificationFailedException $e) {
            $this->assertNotInstanceOf(RetryableNotificationException::class, $e);
            $this->assertStringContainsString('chat not found', $e->getMessage());
        }
    }

    public function testClassifiesOkFalseResponseAsPermanent(): void
    {
        $sender = $this->makeSender([
            new Response(200, [], '{"ok":false,"description":"Bad Request"}'),
        ]);

        $this->expectException(NotificationFailedException::class);
        $sender->send($this->message());
    }

    public function testRejectsMissingBotToken(): void
    {
        $sender = $this->makeSender([], ['telegram' => ['bot_token' => '']]);

        $this->expectException(NotificationFailedException::class);
        $this->expectExceptionMessage('Telegram notifications are not configured');
        $sender->send($this->message());
    }

    public function testRejectsInvalidChatId(): void
    {
        $sender = $this->makeSender([]);

        $this->expectException(NotificationFailedException::class);
        $this->expectExceptionMessage('Invalid telegram chat id');
        $sender->send($this->message('https://t.me/not-a-chat'));
    }

    public function testRedactsBotTokenFromTransportErrors(): void
    {
        $sender = $this->makeSender([
            new ConnectException(
                'Failed to connect to https://api.telegram.org/bot' . self::TOKEN . '/sendMessage',
                new Request('POST', 'https://api.telegram.org/sendMessage')
            ),
        ]);

        try {
            $sender->send($this->message());
            $this->fail('Expected RetryableNotificationException');
        } catch (RetryableNotificationException $e) {
            $this->assertStringNotContainsString(self::TOKEN, $e->getMessage());
            $this->assertStringContainsString('[redacted]', $e->getMessage());
        }
    }

    public function testRateLimitKeyIsStableForNormalizedChatId(): void
    {
        $sender = $this->makeSender([]);

        $this->assertSame(
            $sender->rateLimitKey($this->message('123456789')),
            $sender->rateLimitKey($this->message(' 123456789 '))
        );
        $this->assertNotSame(
            $sender->rateLimitKey($this->message('123456789')),
            $sender->rateLimitKey($this->message('987654321'))
        );
    }
}
