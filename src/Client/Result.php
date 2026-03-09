<?php

declare(strict_types=1);

namespace Wow\SurrealDB\Client;

final class Result
{
    private int $cursor = 0;

    /** @param list<array<string, mixed>> $rows */
    public function __construct(
        private readonly array $rows,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function fetchAllAssociative(): array
    {
        return $this->rows;
    }

    /** @return array<string, mixed>|null */
    public function fetchAssociative(): ?array
    {
        return $this->rows[$this->cursor++] ?? null;
    }

    public function fetchOne(): mixed
    {
        $row = $this->rows[0] ?? null;

        if (!\is_array($row)) {
            return null;
        }

        return reset($row) ?: null;
    }

    public function rowCount(): int
    {
        return \count($this->rows);
    }

    public function free(): void
    {
        $this->cursor = 0;
    }
}
