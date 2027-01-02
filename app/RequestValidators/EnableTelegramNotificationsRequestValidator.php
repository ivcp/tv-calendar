<?php

declare(strict_types=1);

namespace App\RequestValidators;

use App\Contracts\RequestValidatorInterface;
use App\Exception\ValidationException;
use App\Services\TelegramChatIdValidator;
use Valitron\Validator;

class EnableTelegramNotificationsRequestValidator implements RequestValidatorInterface
{
    public function validate(array $data): array
    {
        if (isset($data['telegramChatId']) && is_string($data['telegramChatId'])) {
            $data['telegramChatId'] = trim($data['telegramChatId']);
        }

        $v = new Validator($data);

        $v->rule('required', ['telegramChatId']);
        $v->rule('lengthMax', 'telegramChatId', 32);
        $v->rule(
            static fn (string $field, mixed $value): bool => TelegramChatIdValidator::isValid(
                is_string($value) ? $value : null
            ),
            'telegramChatId'
        )->message('Chat ID must be a numeric Telegram chat ID (for example 123456789 or -1001234567890)');

        if (! $v->validate()) {
            throw new ValidationException($v->errors());
        }

        return $data;
    }
}
