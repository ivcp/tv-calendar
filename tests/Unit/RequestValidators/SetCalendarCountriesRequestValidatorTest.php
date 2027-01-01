<?php

declare(strict_types=1);

namespace Tests\Unit\RequestValidators;

use App\Exception\ValidationException;
use App\RequestValidators\SetCalendarCountriesRequestValidator;
use PHPUnit\Framework\TestCase;

final class SetCalendarCountriesRequestValidatorTest extends TestCase
{
    public function testItAcceptsValidPerTabCountriesAndDeduplicatesTrimmedNames(): void
    {
        $validator = new SetCalendarCountriesRequestValidator();

        $data = $validator->validate([
            'tab' => 'popular',
            'countries' => [' United States ', 'Japan', 'United States', '__no_country__'],
        ]);

        $this->assertSame(
            ['United States', 'Japan', '__no_country__'],
            $data['countries']
        );
    }

    public function testItAcceptsAnEmptyCountryListToClearTheFilter(): void
    {
        $validator = new SetCalendarCountriesRequestValidator();

        $data = $validator->validate([
            'tab' => 'premieres',
            'countries' => [],
        ]);

        $this->assertSame([], $data['countries']);
    }

    public function testItRejectsInvalidPayloads(): void
    {
        $validator = new SetCalendarCountriesRequestValidator();

        foreach ([
            ['tab' => 'popular', 'countries' => ['']],
            ['tab' => 'popular', 'countries' => [123]],
            ['tab' => 'popular', 'countries' => 'Japan'],
            ['tab' => 'popular', 'countries' => array_fill(0, 101, 'Japan')],
            ['tab' => 'user', 'countries' => ['Japan']],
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
