<?php

declare(strict_types=1);

namespace App\RequestValidators;

use App\Contracts\RequestValidatorInterface;
use App\Exception\ValidationException;
use Valitron\Validator;

class CreateSharedListRequestValidator implements RequestValidatorInterface
{
    public function validate(array $data): array
    {
        $v = new Validator($data);
        $v->rule('required', ['title', 'shows']);
        $v->rule('optional', 'description');
        $v->rule('array', 'shows');
        $v->rule(fn ($field, $value) => is_string($value), 'title')
            ->message('Title must be text.');
        $v->rule(fn ($field, $value) => $value === null || is_string($value), 'description')
            ->message('Description must be text.');

        if (! $v->validate()) {
            throw new ValidationException($v->errors());
        }

        return $data;
    }
}
