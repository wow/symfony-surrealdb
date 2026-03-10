<?php

declare(strict_types=1);

namespace Wow\SurrealDB\Bundle\DataCollector;

use Symfony\Bundle\FrameworkBundle\DataCollector\AbstractDataCollector;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class SurrealDBDataCollector extends AbstractDataCollector
{
    /** @var list<array{sql: string, params: array, time: float, connection: string}> */
    private array $queries = [];

    public function collect(Request $request, Response $response, ?\Throwable $exception = null): void
    {
        $this->data = [
            'queries' => $this->queries,
            'query_count' => \count($this->queries),
            'total_time' => array_sum(array_column($this->queries, 'time')),
        ];
    }

    public function reset(): void
    {
        parent::reset();
        $this->queries = [];
    }

    /**
     * @param array<string, mixed> $params
     */
    public function addQuery(string $sql, array $params, float $time, string $connection = 'default'): void
    {
        $this->queries[] = [
            'sql' => $sql,
            'params' => $params,
            'time' => $time,
            'connection' => $connection,
        ];
    }

    public function getQueryCount(): int
    {
        return $this->data['query_count'] ?? 0;
    }

    public function getTotalTime(): float
    {
        return $this->data['total_time'] ?? 0.0;
    }

    /**
     * @return list<array{sql: string, params: array, time: float, connection: string}>
     */
    public function getQueries(): array
    {
        return $this->data['queries'] ?? [];
    }

    public static function getTemplate(): string
    {
        return '@SurrealDB/Collector/surrealdb.html.twig';
    }

    public function getName(): string
    {
        return 'surrealdb';
    }
}
