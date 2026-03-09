<?php

declare(strict_types=1);

namespace Wow\SurrealDB\Client;

final readonly class PaginatedResult
{
    /** @param list<array<string, mixed>> $items */
    public function __construct(
        public array $items,
        public int $total,
        public int $page,
        public int $pages,
        public int $limit,
    ) {
    }

    public function hasNextPage(): bool
    {
        return $this->page < $this->pages;
    }

    public function hasPreviousPage(): bool
    {
        return $this->page > 1;
    }
}
