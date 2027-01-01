<?php

declare(strict_types=1);

namespace App\RequestValidators;

use App\Contracts\RequestValidatorInterface;
use App\Exception\ValidationException;
use Valitron\Validator;

class SetCalendarCountriesRequestValidator implements RequestValidatorInterface
{
    private const MAX_COUNTRIES = 100;
    private const MAX_NAME_LENGTH = 255;

    public function validate(array $data): array
    {
        $v = new Validator($data);

        $v->rule('required', ['tab', 'countries']);
        $v->rule('in', 'tab', ['popular', 'premieres']);

        if (! $v->validate()) {
            throw new ValidationException($v->errors());
        }

        if (! is_array($data['countries'])) {
            throw new ValidationException(['countries' => ['Countries must be a list']]);
        }

        if (count($data['countries']) > self::MAX_COUNTRIES) {
            throw new ValidationException([
                'countries' => ['Too many countries selected'],
            ]);
        }

        $countries = [];
        foreach ($data['countries'] as $country) {
            if (! is_string($country)) {
                throw new ValidationException(['countries' => ['Invalid country selected']]);
            }

            $country = trim($country);
            if ($country === '' || mb_strlen($country) > self::MAX_NAME_LENGTH) {
                throw new ValidationException(['countries' => ['Invalid country selected']]);
            }

            $countries[] = $country;
        }

        $data['countries'] = array_values(array_unique($countries));

        return $data;
    }
}
