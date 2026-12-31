<?php

declare(strict_types=1);

namespace App\RequestValidators;

use App\Contracts\RequestValidatorInterface;
use App\Enum\WeightLevel;
use App\Exception\ValidationException;
use Valitron\Validator;

class SetCalendarWeightLevelsRequestValidator implements RequestValidatorInterface
{
    public function validate(array $data): array
    {
        $v = new Validator($data);
        $values = array_column(WeightLevel::cases(), 'value');

        $v->rule('required', ['popularWeightLevel', 'premieresWeightLevel']);
        $v->rule('in', 'popularWeightLevel', $values);
        $v->rule('in', 'premieresWeightLevel', $values);

        if (! $v->validate()) {
            throw new ValidationException($v->errors());
        }

        return $data;
    }
}
