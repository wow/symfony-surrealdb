<?php

declare(strict_types=1);

namespace Wow\SurrealDB\Client;

use Wow\SurrealDB\Bundle\DataCollector\SurrealDBDataCollector;

final readonly class ProfilingConnection implements ConnectionInterface
{
    public function __construct(
        private ConnectionInterface $inner,
        private SurrealDBDataCollector $collector,
        private string $connectionName = 'default',
    ) {
    }

    public function executeQuery(string $sql, array $params = []): Result
    {
        $start = microtime(true);
        $result = $this->inner->executeQuery($sql, $params);
        $this->collector->addQuery($sql, $params, microtime(true) - $start, $this->connectionName);

        return $result;
    }

    public function executeStatement(string $sql, array $params = []): int
    {
        $start = microtime(true);
        $result = $this->inner->executeStatement($sql, $params);
        $this->collector->addQuery($sql, $params, microtime(true) - $start, $this->connectionName);

        return $result;
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        $start = microtime(true);
        $result = $this->inner->fetchAll($sql, $params);
        $this->collector->addQuery($sql, $params, microtime(true) - $start, $this->connectionName);

        return $result;
    }

    public function fetchOne(string $sql, array $params = []): ?array
    {
        $start = microtime(true);
        $result = $this->inner->fetchOne($sql, $params);
        $this->collector->addQuery($sql, $params, microtime(true) - $start, $this->connectionName);

        return $result;
    }

    public function fetchScalar(string $sql, array $params = []): mixed
    {
        $start = microtime(true);
        $result = $this->inner->fetchScalar($sql, $params);
        $this->collector->addQuery($sql, $params, microtime(true) - $start, $this->connectionName);

        return $result;
    }

    public function insert(string $table, array $data): array
    {
        $start = microtime(true);
        $result = $this->inner->insert($table, $data);
        $this->collector->addQuery('RPC create '.$table, $data, microtime(true) - $start, $this->connectionName);

        return $result;
    }

    public function update(string $id, array $data): array
    {
        $start = microtime(true);
        $result = $this->inner->update($id, $data);
        $this->collector->addQuery('RPC merge '.$id, $data, microtime(true) - $start, $this->connectionName);

        return $result;
    }

    public function delete(string $id): void
    {
        $start = microtime(true);
        $this->inner->delete($id);
        $this->collector->addQuery('RPC delete '.$id, [], microtime(true) - $start, $this->connectionName);
    }

    public function select(string $thing): mixed
    {
        $start = microtime(true);
        $result = $this->inner->select($thing);
        $this->collector->addQuery('RPC select '.$thing, [], microtime(true) - $start, $this->connectionName);

        return $result;
    }

    public function paginate(string $sql, int $page, int $limit = 20, array $params = []): PaginatedResult
    {
        $start = microtime(true);
        $result = $this->inner->paginate($sql, $page, $limit, $params);
        $this->collector->addQuery($sql, $params + ['_page' => $page, '_limit' => $limit], microtime(true) - $start, $this->connectionName);

        return $result;
    }

    public function beginTransaction(): void
    {
        $start = microtime(true);
        $this->inner->beginTransaction();
        $this->collector->addQuery('BEGIN TRANSACTION', [], microtime(true) - $start, $this->connectionName);
    }

    public function commit(): void
    {
        $start = microtime(true);
        $this->inner->commit();
        $this->collector->addQuery('COMMIT TRANSACTION', [], microtime(true) - $start, $this->connectionName);
    }

    public function rollBack(): void
    {
        $start = microtime(true);
        $this->inner->rollBack();
        $this->collector->addQuery('CANCEL TRANSACTION', [], microtime(true) - $start, $this->connectionName);
    }

    public function transactional(callable $callback): mixed
    {
        $this->beginTransaction();

        try {
            $result = $callback($this);
            $this->commit();

            return $result;
        } catch (\Throwable $e) {
            $this->rollBack();

            throw $e;
        }
    }
}
