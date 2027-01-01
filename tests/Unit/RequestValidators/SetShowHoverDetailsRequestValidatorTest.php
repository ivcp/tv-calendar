<?php

declare(strict_types=1);

namespace Tests\Unit\RequestValidators;

use App\Exception\ValidationException;
use App\RequestValidators\SetShowHoverDetailsRequestValidator;
use PHPUnit\Framework\TestCase;

final class SetShowHoverDetailsRequestValidatorTest extends TestCase
{
    public function testItAcceptsBooleans(): void
    {
        $validator = new SetShowHoverDetailsRequestValidator();

        $this->assertTrue($validator->validate(['showHoverDetails' => true])['showHoverDetails']);
        $this->assertFalse($validator->validate(['showHoverDetails' => false])['showHoverDetails']);
    }

    public function testItRejectsMissingOrNonBooleanValues(): void
    {
        $validator = new SetShowHoverDetailsRequestValidator();

        foreach ([
            [],
            ['showHoverDetails' => 'yes'],
            ['showHoverDetails' => 1],
        ] as $invalidData) {
            try {
                $validator->validate($invalidData);
                $this->fail('Expected ValidationException');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
