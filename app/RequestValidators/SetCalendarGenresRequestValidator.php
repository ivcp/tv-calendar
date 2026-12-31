<?php

declare(strict_types=1);

namespace App\RequestValidators;

use App\Contracts\RequestValidatorInterface;
use App\Enum\Genres;
use App\Exception\ValidationException;
use Valitron\Validator;

class SetCalendarGenresRequestValidator implements RequestValidatorInterface
{
    public function validate(array $data): array
    {
        $v = new Validator($data);

        $v->rule('required', ['tab', 'genres']);
        $v->rule('in', 'tab', ['popular', 'premieres']);

        if (! $v->validate()) {
            throw new ValidationException($v->errors());
        }

        if (! is_array($data['genres'])) {
            throw new ValidationException(['genres' => ['Genres must be a list']]);
        }

        $allowed = array_column(
            array_filter(
                Genres::cases(),
                static fn(Genres $genre): bool => $genre !== Genres::Default
            ),
            'value'
        );

        foreach ($data['genres'] as $genre) {
            if (! is_string($genre) || ! in_array($genre, $allowed, true)) {
                throw new ValidationException(['genres' => ['Invalid genre selected']]);
            }
        }

        $data['genres'] = array_values(array_unique($data['genres']));

        return $data;
    }
}
