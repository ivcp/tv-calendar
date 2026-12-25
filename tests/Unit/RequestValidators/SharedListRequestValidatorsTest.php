<?php

declare(strict_types=1);

namespace Tests\Unit\RequestValidators;

use App\Exception\ValidationException;
use App\RequestValidators\CreateSharedListRequestValidator;
use App\RequestValidators\ReorderSharedListRequestValidator;
use App\RequestValidators\UpdateSharedListRequestValidator;
use PHPUnit\Framework\TestCase;

class SharedListRequestValidatorsTest extends TestCase
{
    public function testCreateAcceptsValidData(): void
    {
        $validator = new CreateSharedListRequestValidator();
        $data = ['title' => 'My list', 'description' => 'A note', 'shows' => ['1', '2']];

        $this->assertSame($data, $validator->validate($data));
        $this->assertSame(
            ['title' => 'My list', 'shows' => [1]],
            $validator->validate(['title' => 'My list', 'shows' => [1]])
        );
    }

    public function testCreateRejectsMissingOrMalformedFields(): void
    {
        $validator = new CreateSharedListRequestValidator();

        $this->assertRejected($validator, [], ['title', 'shows']);
        $this->assertRejected($validator, ['title' => 'List'], ['shows']);
        $this->assertRejected($validator, ['title' => ['array'], 'shows' => [1]], ['title']);
        $this->assertRejected(
            $validator,
            ['title' => 'List', 'description' => ['array'], 'shows' => [1]],
            ['description']
        );
        $this->assertRejected($validator, ['title' => 'List', 'shows' => 'not-an-array'], ['shows']);
    }

    public function testUpdateAcceptsValidData(): void
    {
        $validator = new UpdateSharedListRequestValidator();

        $this->assertSame(['title' => 'New title'], $validator->validate(['title' => 'New title']));
        $this->assertSame(
            ['title' => 'New title', 'description' => null],
            $validator->validate(['title' => 'New title', 'description' => null])
        );
    }

    public function testUpdateRejectsMissingOrMalformedFields(): void
    {
        $validator = new UpdateSharedListRequestValidator();

        $this->assertRejected($validator, [], ['title']);
        $this->assertRejected($validator, ['title' => ['array']], ['title']);
        $this->assertRejected($validator, ['title' => 'Title', 'description' => ['array']], ['description']);
    }

    public function testReorderAcceptsAnArrayOfShows(): void
    {
        $validator = new ReorderSharedListRequestValidator();
        $data = ['shows' => ['2', '1']];

        $this->assertSame($data, $validator->validate($data));
    }

    public function testReorderRejectsMissingOrMalformedShows(): void
    {
        $validator = new ReorderSharedListRequestValidator();

        $this->assertRejected($validator, [], ['shows']);
        $this->assertRejected($validator, ['shows' => 'not-an-array'], ['shows']);
    }

    private function assertRejected(object $validator, array $data, array $expectedFields): void
    {
        try {
            $validator->validate($data);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $e) {
            foreach ($expectedFields as $field) {
                $this->assertArrayHasKey($field, $e->errors);
            }
        }
    }
}
