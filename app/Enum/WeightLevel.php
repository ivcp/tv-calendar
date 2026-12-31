<?php

declare(strict_types=1);

namespace App\Enum;

enum WeightLevel: string
{
    case Fewer = 'fewer';
    case Default = 'default';
    case More = 'more';
}
