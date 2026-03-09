<?php

declare(strict_types=1);

namespace Wow\SurrealDB\Tests\Unit\Client;

use PHPUnit\Framework\TestCase;
use Wow\SurrealDB\Client\PaginatedResult;

class PaginatedResultTest extends TestCase
{
    public function testHasNextPageReturnsTrueWhenNotOnLastPage(): void
    {
        $result = new PaginatedResult(items: [], total: 50, page: 1, pages: 3, limit: 20);

        $this->assertTrue($result->hasNextPage());
    }

    public function testHasNextPageReturnsFalseOnLastPage(): void
    {
        $result = new PaginatedResult(items: [], total: 50, page: 3, pages: 3, limit: 20);

        $this->assertFalse($result->hasNextPage());
    }

    public function testHasPreviousPageReturnsTrueWhenNotOnFirstPage(): void
    {
        $result = new PaginatedResult(items: [], total: 50, page: 2, pages: 3, limit: 20);

        $this->assertTrue($result->hasPreviousPage());
    }

    public function testHasPreviousPageReturnsFalseOnFirstPage(): void
    {
        $result = new PaginatedResult(items: [], total: 50, page: 1, pages: 3, limit: 20);

        $this->assertFalse($result->hasPreviousPage());
    }

    public function testSinglePageResult(): void
    {
        $result = new PaginatedResult(items: [['id' => '1']], total: 1, page: 1, pages: 1, limit: 20);

        $this->assertFalse($result->hasNextPage());
        $this->assertFalse($result->hasPreviousPage());
        $this->assertCount(1, $result->items);
    }
}
