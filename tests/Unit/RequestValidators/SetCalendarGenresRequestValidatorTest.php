<?php

declare(strict_types=1);

namespace Tests\Unit\RequestValidators;

use App\Exception\ValidationException;
use App\RequestValidators\SetCalendarGenresRequestValidator;
use PHPUnit\Framework\TestCase;

final class SetCalendarGenresRequestValidatorTest extends TestCase
{
    public function testItAcceptsValidPerTabGenresAndDeduplicates(): void
    {
        $validator = new SetCalendarGenresRequestValidator();

        $data = $validator->validate([
            'tab' => 'popular',
            'genres' => ['Drama', 'Comedy', 'Drama'],
        ]);

        $this->assertSame(['Drama', 'Comedy'], $data['genres']);
    }

    public function testItAcceptsAnEmptyGenreListToClearTheFilter(): void
    {
        $validator = new SetCalendarGenresRequestValidator();

        $data = $validator->validate([
            'tab' => 'premieres',
            'genres' => [],
        ]);

        $this->assertSame([], $data['genres']);
    }

    public function testItRejectsUnknownGenresAndTabs(): void
    {
        $validator = new SetCalendarGenresRequestValidator();

        foreach ([
            ['tab' => 'popular', 'genres' => ['NotAGenre']],
            ['tab' => 'popular', 'genres' => ['All']],
            ['tab' => 'user', 'genres' => ['Drama']],
            ['tab' => 'popular', 'genres' => 'Drama'],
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
