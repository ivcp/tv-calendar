<?php

declare(strict_types=1);

namespace Tests\Unit\RequestValidators;

use App\Exception\ValidationException;
use App\RequestValidators\SetCalendarNetworksRequestValidator;
use PHPUnit\Framework\TestCase;

final class SetCalendarNetworksRequestValidatorTest extends TestCase
{
    public function testItAcceptsValidPerTabNetworksAndDeduplicatesTrimmedNames(): void
    {
        $validator = new SetCalendarNetworksRequestValidator();

        $data = $validator->validate([
            'tab' => 'popular',
            'networks' => [' HBO ', 'Netflix', 'HBO'],
        ]);

        $this->assertSame(['HBO', 'Netflix'], $data['networks']);
    }

    public function testItAcceptsAnEmptyNetworkListToClearTheFilter(): void
    {
        $validator = new SetCalendarNetworksRequestValidator();

        $data = $validator->validate([
            'tab' => 'premieres',
            'networks' => [],
        ]);

        $this->assertSame([], $data['networks']);
    }

    public function testItRejectsInvalidPayloads(): void
    {
        $validator = new SetCalendarNetworksRequestValidator();

        foreach ([
            ['tab' => 'popular', 'networks' => ['']],
            ['tab' => 'popular', 'networks' => [123]],
            ['tab' => 'popular', 'networks' => 'Netflix'],
            ['tab' => 'popular', 'networks' => array_fill(0, 101, 'HBO')],
            ['tab' => 'user', 'networks' => ['HBO']],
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
