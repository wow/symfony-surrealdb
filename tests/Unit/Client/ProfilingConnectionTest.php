<?php

declare(strict_types=1);

namespace Wow\SurrealDB\Tests\Unit\Client;

use PHPUnit\Framework\TestCase;
use Wow\SurrealDB\Bundle\DataCollector\SurrealDBDataCollector;
use Wow\SurrealDB\Client\ConnectionInterface;
use Wow\SurrealDB\Client\PaginatedResult;
use Wow\SurrealDB\Client\ProfilingConnection;
use Wow\SurrealDB\Client\Result;

final class ProfilingConnectionTest extends TestCase
{
    private ConnectionInterface $inner;
    private SurrealDBDataCollector $collector;
    private ProfilingConnection $connection;

    protected function setUp(): void
    {
        $this->inner = $this->createMock(ConnectionInterface::class);
        $this->collector = new SurrealDBDataCollector();
        $this->connection = new ProfilingConnection($this->inner, $this->collector, 'test');
    }

    public function testExecuteQueryDelegatesAndCollects(): void
    {
        $result = new Result([]);
        $this->inner->method('executeQuery')->willReturn($result);

        $actual = $this->connection->executeQuery('SELECT * FROM user', ['id' => 1]);

        self::assertSame($result, $actual);
        $this->assertQueryCollected('SELECT * FROM user', ['id' => 1]);
    }

    public function testExecuteStatementDelegatesAndCollects(): void
    {
        $this->inner->method('executeStatement')->willReturn(3);

        $actual = $this->connection->executeStatement('DELETE FROM user WHERE active = $active', ['active' => false]);

        self::assertSame(3, $actual);
        $this->assertQueryCollected('DELETE FROM user WHERE active = $active', ['active' => false]);
    }

    public function testFetchAllDelegatesAndCollects(): void
    {
        $rows = [['id' => '1', 'name' => 'Alice']];
        $this->inner->method('fetchAll')->willReturn($rows);

        $actual = $this->connection->fetchAll('SELECT * FROM user');

        self::assertSame($rows, $actual);
        $this->assertQueryCollected('SELECT * FROM user');
    }

    public function testFetchOneDelegatesAndCollects(): void
    {
        $row = ['id' => '1', 'name' => 'Alice'];
        $this->inner->method('fetchOne')->willReturn($row);

        $actual = $this->connection->fetchOne('SELECT * FROM user LIMIT 1');

        self::assertSame($row, $actual);
        $this->assertQueryCollected('SELECT * FROM user LIMIT 1');
    }

    public function testFetchScalarDelegatesAndCollects(): void
    {
        $this->inner->method('fetchScalar')->willReturn(42);

        $actual = $this->connection->fetchScalar('SELECT count() FROM user GROUP ALL');

        self::assertSame(42, $actual);
        $this->assertQueryCollected('SELECT count() FROM user GROUP ALL');
    }

    public function testInsertDelegatesAndCollects(): void
    {
        $record = ['id' => 'user:1', 'name' => 'Alice'];
        $this->inner->method('insert')->willReturn($record);

        $actual = $this->connection->insert('user', ['name' => 'Alice']);

        self::assertSame($record, $actual);
        $this->assertQueryCollected('RPC create user', ['name' => 'Alice']);
    }

    public function testUpdateDelegatesAndCollects(): void
    {
        $record = ['id' => 'user:1', 'name' => 'Bob'];
        $this->inner->method('update')->willReturn($record);

        $actual = $this->connection->update('user:1', ['name' => 'Bob']);

        self::assertSame($record, $actual);
        $this->assertQueryCollected('RPC merge user:1', ['name' => 'Bob']);
    }

    public function testDeleteDelegatesAndCollects(): void
    {
        $this->connection->delete('user:1');

        $this->assertQueryCollected('RPC delete user:1');
    }

    public function testSelectDelegatesAndCollects(): void
    {
        $this->inner->method('select')->willReturn([['id' => 'user:1']]);

        $actual = $this->connection->select('user');

        self::assertSame([['id' => 'user:1']], $actual);
        $this->assertQueryCollected('RPC select user');
    }

    public function testPaginateDelegatesAndCollects(): void
    {
        $paginatedResult = new PaginatedResult(items: [], total: 0, page: 1, pages: 1, limit: 20);
        $this->inner->method('paginate')->willReturn($paginatedResult);

        $actual = $this->connection->paginate('SELECT * FROM user', 2, 10, ['active' => true]);

        self::assertSame($paginatedResult, $actual);
        $this->assertQueryCollected('SELECT * FROM user', ['active' => true, '_page' => 2, '_limit' => 10]);
    }

    public function testBeginTransactionDelegatesAndCollects(): void
    {
        $this->connection->beginTransaction();

        $this->assertQueryCollected('BEGIN TRANSACTION');
    }

    public function testCommitDelegatesAndCollects(): void
    {
        $this->connection->commit();

        $this->assertQueryCollected('COMMIT TRANSACTION');
    }

    public function testRollBackDelegatesAndCollects(): void
    {
        $this->connection->rollBack();

        $this->assertQueryCollected('CANCEL TRANSACTION');
    }

    public function testTransactionalSuccessTracksBeginAndCommit(): void
    {
        $result = $this->connection->transactional(function (ConnectionInterface $conn) {
            return 'ok';
        });

        self::assertSame('ok', $result);

        $this->collector->collect(
            new \Symfony\Component\HttpFoundation\Request(),
            new \Symfony\Component\HttpFoundation\Response(),
        );

        $queries = $this->collector->getQueries();
        self::assertCount(2, $queries);
        self::assertSame('BEGIN TRANSACTION', $queries[0]['sql']);
        self::assertSame('COMMIT TRANSACTION', $queries[1]['sql']);
    }

    public function testTransactionalFailureTracksBeginAndCancel(): void
    {
        $exception = new \RuntimeException('fail');

        try {
            $this->connection->transactional(function () use ($exception) {
                throw $exception;
            });
            self::fail('Expected exception was not thrown');
        } catch (\RuntimeException $e) {
            self::assertSame($exception, $e);
        }

        $this->collector->collect(
            new \Symfony\Component\HttpFoundation\Request(),
            new \Symfony\Component\HttpFoundation\Response(),
        );

        $queries = $this->collector->getQueries();
        self::assertCount(2, $queries);
        self::assertSame('BEGIN TRANSACTION', $queries[0]['sql']);
        self::assertSame('CANCEL TRANSACTION', $queries[1]['sql']);
    }

    public function testTransactionalPassesDecoratorToCallback(): void
    {
        $captured = null;

        $this->connection->transactional(function (ConnectionInterface $conn) use (&$captured) {
            $captured = $conn;

            return null;
        });

        self::assertSame($this->connection, $captured);
    }

    public function testQueryTimeIsPositive(): void
    {
        $this->inner->method('fetchAll')->willReturn([]);

        $this->connection->fetchAll('SELECT 1');

        $this->collector->collect(
            new \Symfony\Component\HttpFoundation\Request(),
            new \Symfony\Component\HttpFoundation\Response(),
        );

        $queries = $this->collector->getQueries();
        self::assertGreaterThanOrEqual(0.0, $queries[0]['time']);
    }

    public function testConnectionNameIsRecorded(): void
    {
        $this->inner->method('fetchAll')->willReturn([]);

        $this->connection->fetchAll('SELECT 1');

        $this->collector->collect(
            new \Symfony\Component\HttpFoundation\Request(),
            new \Symfony\Component\HttpFoundation\Response(),
        );

        self::assertSame('test', $this->collector->getQueries()[0]['connection']);
    }

    /**
     * @param array<string, mixed> $expectedParams
     */
    private function assertQueryCollected(string $expectedSql, array $expectedParams = []): void
    {
        $this->collector->collect(
            new \Symfony\Component\HttpFoundation\Request(),
            new \Symfony\Component\HttpFoundation\Response(),
        );

        $queries = $this->collector->getQueries();
        self::assertNotEmpty($queries, 'Expected at least one query to be collected');

        $last = end($queries);
        self::assertSame($expectedSql, $last['sql']);
        self::assertSame($expectedParams, $last['params']);
        self::assertSame('test', $last['connection']);
        self::assertGreaterThanOrEqual(0.0, $last['time']);
    }
}
