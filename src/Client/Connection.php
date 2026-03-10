<?php

declare(strict_types=1);

namespace Wow\SurrealDB\Client;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Wow\SurrealDB\Client\Exception\AuthenticationException;
use Wow\SurrealDB\Client\Exception\ConnectionException;
use Wow\SurrealDB\Client\Exception\QueryException;

final class Connection implements ConnectionInterface
{
    private int $rpcId = 0;
    private bool $authenticated = false;
    private ?string $token = null;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $url,
        private readonly string $username,
        private readonly string $password,
        private readonly string $namespace,
        private readonly string $database,
        private readonly int $timeout = 5,
    ) {
    }

    public function executeQuery(string $sql, array $params = []): Result
    {
        $data = $this->rpc('query', empty($params) ? [$sql] : [$sql, $params]);

        $rows = $this->extractRows($data);

        return new Result($rows);
    }

    public function executeStatement(string $sql, array $params = []): int
    {
        $data = $this->rpc('query', empty($params) ? [$sql] : [$sql, $params]);

        $rows = $this->extractRows($data);

        return \count($rows);
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->executeQuery($sql, $params)->fetchAllAssociative();
    }

    public function fetchOne(string $sql, array $params = []): ?array
    {
        $rows = $this->fetchAll($sql, $params);
        $row = $rows[0] ?? null;

        return \is_array($row) && $row ? $row : null;
    }

    public function fetchScalar(string $sql, array $params = []): mixed
    {
        $data = $this->rpc('query', empty($params) ? [$sql] : [$sql, $params]);

        // For RETURN queries, the result is the value itself (not wrapped in rows)
        $lastStatement = $this->getLastStatement($data);

        if (\is_array($lastStatement) && array_is_list($lastStatement)) {
            // SELECT-style result: array of rows
            $row = $lastStatement[0] ?? null;

            return \is_array($row) ? reset($row) : $lastStatement[0] ?? null;
        }

        // RETURN-style result: the value directly
        return $lastStatement;
    }

    public function insert(string $table, array $data): array
    {
        $result = $this->rpc('create', [$table, $data]);

        return $this->normalizeRecord($result);
    }

    public function update(string $id, array $data): array
    {
        $result = $this->rpc('merge', [$id, $data]);

        return $this->normalizeRecord($result);
    }

    public function delete(string $id): void
    {
        $this->rpc('delete', [$id]);
    }

    public function select(string $thing): mixed
    {
        $result = $this->rpc('select', [$thing]);

        return $this->normalizeValue($result);
    }

    public function paginate(string $sql, int $page, int $limit = 20, array $params = []): PaginatedResult
    {
        $page = max(1, $page);
        $start = ($page - 1) * $limit;

        $countSql = preg_replace('/\s+ORDER\s+BY\s+.*/i', '', $sql);
        $countQuery = "SELECT count() FROM ({$countSql}) GROUP ALL";
        $pagedSql = $sql." LIMIT {$limit} START {$start}";

        $combined = $countQuery.'; '.$pagedSql;
        $data = $this->rpc('query', empty($params) ? [$combined] : [$combined, $params]);

        // Multi-statement: data is an array of statement results
        $countResult = $data[0]['result'] ?? [];
        $itemsResult = $data[1]['result'] ?? [];

        $countRow = \is_array($countResult) && isset($countResult[0]) ? $countResult[0] : $countResult;
        $total = \is_array($countRow) ? ($countRow['count'] ?? 0) : 0;
        $items = \is_array($itemsResult) ? $this->normalizeRows($itemsResult) : [];

        return new PaginatedResult(
            items: $items,
            total: (int) $total,
            page: $page,
            pages: $total > 0 ? (int) ceil($total / $limit) : 1,
            limit: $limit,
        );
    }

    public function beginTransaction(): void
    {
        $this->rpc('query', ['BEGIN TRANSACTION']);
    }

    public function commit(): void
    {
        $this->rpc('query', ['COMMIT TRANSACTION']);
    }

    public function rollBack(): void
    {
        $this->rpc('query', ['CANCEL TRANSACTION']);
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

    /**
     * Send a JSON-RPC request to SurrealDB.
     */
    private function rpc(string $method, array $params = []): mixed
    {
        $this->ensureAuthenticated();

        $body = [
            'id' => ++$this->rpcId,
            'method' => $method,
            'params' => $params,
        ];

        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'Surreal-NS' => $this->namespace,
            'Surreal-DB' => $this->database,
        ];

        if ($this->token !== null) {
            $headers['Authorization'] = 'Bearer '.$this->token;
        }

        $options = [
            'body' => json_encode($body, \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR),
            'headers' => $headers,
            'timeout' => $this->timeout,
        ];

        try {
            $response = $this->httpClient->request('POST', $this->url.'/rpc', $options);

            $data = $response->toArray(false);
        } catch (\Throwable $e) {
            throw new ConnectionException('SurrealDB request failed: '.$e->getMessage(), 0, $e);
        }

        if (isset($data['error'])) {
            $errorMessage = $data['error']['message'] ?? 'Unknown SurrealDB error';
            throw new QueryException($errorMessage);
        }

        return $data['result'] ?? null;
    }

    /**
     * Authenticate with SurrealDB on first use (lazy connection).
     */
    private function ensureAuthenticated(): void
    {
        if ($this->authenticated) {
            return;
        }

        $body = [
            'id' => ++$this->rpcId,
            'method' => 'signin',
            'params' => [[
                'user' => $this->username,
                'pass' => $this->password,
            ]],
        ];

        try {
            $response = $this->httpClient->request('POST', $this->url.'/rpc', [
                'json' => $body,
                'headers' => [
                    'Accept' => 'application/json',
                    'Surreal-NS' => $this->namespace,
                    'Surreal-DB' => $this->database,
                ],
                'timeout' => $this->timeout,
            ]);

            $data = $response->toArray(false);
        } catch (\Throwable $e) {
            throw new ConnectionException('Failed to connect to SurrealDB: '.$e->getMessage(), 0, $e);
        }

        if (isset($data['error'])) {
            throw new AuthenticationException('SurrealDB authentication failed: '.($data['error']['message'] ?? 'unknown error'));
        }

        // Store the JWT token for subsequent requests.
        // For HTTP transport, each request is independent — the session from signin
        // is not maintained. The token must be passed as Authorization: Bearer on
        // every subsequent rpc() call.
        $this->token = $data['result'] ?? null;

        if (!\is_string($this->token) || '' === $this->token) {
            $this->token = null;
        }

        $this->authenticated = true;
    }

    /**
     * Extract rows from a query() RPC result.
     *
     * SurrealDB query() returns an array of statement results:
     *   [{"result": [...rows], "status": "OK"}, ...]
     *
     * We extract the last statement's rows and normalize them.
     *
     * @return list<array<string, mixed>>
     */
    private function extractRows(mixed $data): array
    {
        $lastStatement = $this->getLastStatement($data);

        if (!\is_array($lastStatement)) {
            return [];
        }

        // If it's a list of rows, normalize each row
        if (array_is_list($lastStatement)) {
            return $this->normalizeRows($lastStatement);
        }

        // Single associative array (e.g., RETURN {...})
        return [$this->normalizeRecord($lastStatement)];
    }

    /**
     * Get the result of the last statement from a query() response.
     */
    private function getLastStatement(mixed $data): mixed
    {
        if (!\is_array($data)) {
            return $data;
        }

        // JSON-RPC query result is an array of statements: [{result: ..., status: ...}, ...]
        if (isset($data[0]) && \is_array($data[0]) && \array_key_exists('result', $data[0])) {
            $last = end($data);

            return $last['result'] ?? null;
        }

        // Already unwrapped (direct result)
        return $data;
    }

    /**
     * Normalize a list of rows.
     *
     * @return list<array<string, mixed>>
     */
    private function normalizeRows(array $rows): array
    {
        return array_values(array_map($this->normalizeRecord(...), $rows));
    }

    /**
     * Normalize a single record, converting RecordId-like values to strings.
     *
     * @return array<string, mixed>
     */
    private function normalizeRecord(mixed $record): array
    {
        if (!\is_array($record)) {
            return [];
        }

        $normalized = [];
        foreach ($record as $key => $value) {
            $normalized[$key] = $this->normalizeValue($value);
        }

        return $normalized;
    }

    /**
     * Recursively normalize values, converting objects to their string/array representations.
     */
    private function normalizeValue(mixed $value): mixed
    {
        if (\is_array($value)) {
            if (array_is_list($value)) {
                return array_map($this->normalizeValue(...), $value);
            }

            return $this->normalizeRecord($value);
        }

        if (\is_object($value) && method_exists($value, '__toString')) {
            return (string) $value;
        }

        return $value;
    }
}
