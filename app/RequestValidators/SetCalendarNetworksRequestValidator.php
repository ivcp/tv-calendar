<?php

declare(strict_types=1);

namespace App\RequestValidators;

use App\Contracts\RequestValidatorInterface;
use App\Exception\ValidationException;
use Valitron\Validator;

class SetCalendarNetworksRequestValidator implements RequestValidatorInterface
{
    private const MAX_NETWORKS = 100;
    private const MAX_NAME_LENGTH = 255;

    public function validate(array $data): array
    {
        $v = new Validator($data);

        $v->rule('required', ['tab', 'networks']);
        $v->rule('in', 'tab', ['popular', 'premieres']);

        if (! $v->validate()) {
            throw new ValidationException($v->errors());
        }

        if (! is_array($data['networks'])) {
            throw new ValidationException(['networks' => ['Networks must be a list']]);
        }

        if (count($data['networks']) > self::MAX_NETWORKS) {
            throw new ValidationException([
                'networks' => ['Too many networks selected'],
            ]);
        }

        $networks = [];
        foreach ($data['networks'] as $network) {
            if (! is_string($network)) {
                throw new ValidationException(['networks' => ['Invalid network selected']]);
            }

            $network = trim($network);
            if ($network === '' || mb_strlen($network) > self::MAX_NAME_LENGTH) {
                throw new ValidationException(['networks' => ['Invalid network selected']]);
            }

            $networks[] = $network;
        }

        $data['networks'] = array_values(array_unique($networks));

        return $data;
    }
}
