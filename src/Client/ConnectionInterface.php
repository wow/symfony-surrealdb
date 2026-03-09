<?php

declare(strict_types=1);

namespace Wow\SurrealDB\Client;

interface ConnectionInterface
{
    /**
     * Execute a SurrealQL query and return a Result object.
     *
     * @param array<string, mixed> $params
     */
    public function executeQuery(string $sql, array $params = []): Result;

    /**
     * Execute a SurrealQL statement and return the affected row count.
     *
     * @param array<string, mixed> $params
     */
    public function executeStatement(string $sql, array $params = []): int;

    /**
     * Fetch all rows from a SELECT query.
     *
     * @param array<string, mixed> $params
     *
     * @return list<array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array;

    /**
     * Fetch the first row from a SELECT query, or null if empty.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql, array $params = []): ?array;

    /**
     * Fetch a single scalar value (count, RETURN expression, etc.).
     *
     * @param array<string, mixed> $params
     */
    public function fetchScalar(string $sql, array $params = []): mixed;

    /**
     * Insert a new record into a table.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function insert(string $table, array $data): array;

    /**
     * Merge/update a record by full ID (e.g., "profile:admin").
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function update(string $id, array $data): array;

    /**
     * Delete a record by full ID.
     */
    public function delete(string $id): void;

    /**
     * Select a record or all records from a table.
     */
    public function select(string $thing): mixed;

    /**
     * Paginate a SELECT query (runs count + paged query in one request).
     *
     * @param array<string, mixed> $params
     */
    public function paginate(string $sql, int $page, int $limit = 20, array $params = []): PaginatedResult;

    public function beginTransaction(): void;

    public function commit(): void;

    public function rollBack(): void;

    /**
     * Execute a callback inside a transaction. Auto-commits on success, rolls back on exception.
     */
    public function transactional(callable $callback): mixed;
}
