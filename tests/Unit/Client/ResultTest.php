<?php

declare(strict_types=1);

namespace Wow\SurrealDB\Tests\Unit\Client;

use PHPUnit\Framework\TestCase;
use Wow\SurrealDB\Client\Result;

class ResultTest extends TestCase
{
    public function testFetchAllAssociativeReturnsAllRows(): void
    {
        $rows = [
            ['id' => 'profile:1', 'email' => 'a@test.com'],
            ['id' => 'profile:2', 'email' => 'b@test.com'],
        ];

        $result = new Result($rows);

        $this->assertSame($rows, $result->fetchAllAssociative());
    }

    public function testFetchAssociativeIteratesRows(): void
    {
        $rows = [
            ['id' => 'profile:1'],
            ['id' => 'profile:2'],
        ];

        $result = new Result($rows);

        $this->assertSame(['id' => 'profile:1'], $result->fetchAssociative());
        $this->assertSame(['id' => 'profile:2'], $result->fetchAssociative());
        $this->assertNull($result->fetchAssociative());
    }

    public function testFetchOneReturnsFirstColumnOfFirstRow(): void
    {
        $result = new Result([['count' => 42, 'other' => 'ignored']]);

        $this->assertSame(42, $result->fetchOne());
    }

    public function testFetchOneReturnsNullForEmptyResult(): void
    {
        $result = new Result([]);

        $this->assertNull($result->fetchOne());
    }

    public function testRowCountReturnsNumberOfRows(): void
    {
        $result = new Result([['a' => 1], ['a' => 2], ['a' => 3]]);

        $this->assertSame(3, $result->rowCount());
    }

    public function testFreeResetsCursor(): void
    {
        $result = new Result([['id' => '1'], ['id' => '2']]);

        $result->fetchAssociative();
        $result->fetchAssociative();
        $this->assertNull($result->fetchAssociative());

        $result->free();

        $this->assertSame(['id' => '1'], $result->fetchAssociative());
    }

    public function testEmptyResultBehavior(): void
    {
        $result = new Result([]);

        $this->assertSame([], $result->fetchAllAssociative());
        $this->assertNull($result->fetchAssociative());
        $this->assertNull($result->fetchOne());
        $this->assertSame(0, $result->rowCount());
    }
}
