<?php

declare(strict_types=1);

namespace Wow\SurrealDB\Repository;

use Wow\SurrealDB\Client\ConnectionInterface;
use Wow\SurrealDB\Client\PaginatedResult;

abstract class AbstractRepository
{
    public function __construct(
        protected ConnectionInterface $connection,
    ) {
    }

    abstract protected function getTableName(): string;

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $id): ?array
    {
        return $this->connection->fetchOne(
            \sprintf('SELECT * FROM type::record("%s", $id) LIMIT 1', $this->getTableName()),
            ['id' => $id],
        );
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function insert(array $data): array
    {
        return $this->connection->insert($this->getTableName(), $data);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function update(string $id, array $data): array
    {
        return $this->connection->update($this->getTableName().':'.$id, $data);
    }

    public function delete(string $id): void
    {
        $this->connection->delete($this->getTableName().':'.$id);
    }

    /**
     * @param array<string, mixed> $params
     */
    public function paginate(string $sql, int $page, int $limit = 20, array $params = []): PaginatedResult
    {
        return $this->connection->paginate($sql, $page, $limit, $params);
    }
}
