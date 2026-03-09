<?php

declare(strict_types=1);

namespace Wow\SurrealDB\Tests\Unit\Client;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Wow\SurrealDB\Client\Connection;
use Wow\SurrealDB\Client\Exception\AuthenticationException;
use Wow\SurrealDB\Client\Exception\QueryException;
use Wow\SurrealDB\Client\PaginatedResult;
use Wow\SurrealDB\Client\Result;

class ConnectionTest extends TestCase
{
    private function createConnection(MockHttpClient $httpClient): Connection
    {
        return new Connection(
            httpClient: $httpClient,
            url: 'http://localhost:8000',
            username: 'root',
            password: 'root',
            namespace: 'test',
            database: 'test',
        );
    }

    private function mockSignin(): JsonMockResponse
    {
        return new JsonMockResponse(['result' => 'token123']);
    }

    public function testFetchAllReturnsRows(): void
    {
        $rows = [
            ['id' => 'profile:1', 'email' => 'a@test.com'],
            ['id' => 'profile:2', 'email' => 'b@test.com'],
        ];

        $client = new MockHttpClient([
            $this->mockSignin(),
            new JsonMockResponse(['result' => [['result' => $rows, 'status' => 'OK']]]),
        ]);

        $conn = $this->createConnection($client);
        $result = $conn->fetchAll('SELECT * FROM profile');

        $this->assertCount(2, $result);
        $this->assertSame('a@test.com', $result[0]['email']);
    }

    public function testFetchOneReturnsSingleRow(): void
    {
        $row = ['id' => 'profile:admin', 'email' => 'admin@test.com'];

        $client = new MockHttpClient([
            $this->mockSignin(),
            new JsonMockResponse(['result' => [['result' => [$row], 'status' => 'OK']]]),
        ]);

        $conn = $this->createConnection($client);
        $result = $conn->fetchOne('SELECT * FROM profile WHERE email = $email LIMIT 1', ['email' => 'admin@test.com']);

        $this->assertSame('admin@test.com', $result['email']);
    }

    public function testFetchOneReturnsNullForEmptyResult(): void
    {
        $client = new MockHttpClient([
            $this->mockSignin(),
            new JsonMockResponse(['result' => [['result' => [], 'status' => 'OK']]]),
        ]);

        $conn = $this->createConnection($client);

        $this->assertNull($conn->fetchOne('SELECT * FROM profile WHERE email = $email LIMIT 1', ['email' => 'nobody']));
    }

    public function testFetchScalarReturnsValue(): void
    {
        $client = new MockHttpClient([
            $this->mockSignin(),
            new JsonMockResponse(['result' => [['result' => 42, 'status' => 'OK']]]),
        ]);

        $conn = $this->createConnection($client);
        $result = $conn->fetchScalar('RETURN 42');

        $this->assertSame(42, $result);
    }

    public function testExecuteQueryReturnsResult(): void
    {
        $client = new MockHttpClient([
            $this->mockSignin(),
            new JsonMockResponse(['result' => [['result' => [['id' => '1']], 'status' => 'OK']]]),
        ]);

        $conn = $this->createConnection($client);
        $result = $conn->executeQuery('SELECT * FROM test');

        $this->assertInstanceOf(Result::class, $result);
        $this->assertSame(1, $result->rowCount());
    }

    public function testExecuteStatementReturnsAffectedCount(): void
    {
        $client = new MockHttpClient([
            $this->mockSignin(),
            new JsonMockResponse(['result' => [['result' => [['id' => '1'], ['id' => '2']], 'status' => 'OK']]]),
        ]);

        $conn = $this->createConnection($client);

        $this->assertSame(2, $conn->executeStatement('UPDATE profile SET active = true'));
    }

    public function testInsertReturnsCreatedRecord(): void
    {
        $created = ['id' => 'profile:abc', 'email' => 'new@test.com'];

        $client = new MockHttpClient([
            $this->mockSignin(),
            new JsonMockResponse(['result' => $created]),
        ]);

        $conn = $this->createConnection($client);
        $result = $conn->insert('profile', ['email' => 'new@test.com']);

        $this->assertSame('new@test.com', $result['email']);
    }

    public function testUpdateReturnsMergedRecord(): void
    {
        $updated = ['id' => 'profile:admin', 'name' => 'Updated'];

        $client = new MockHttpClient([
            $this->mockSignin(),
            new JsonMockResponse(['result' => $updated]),
        ]);

        $conn = $this->createConnection($client);
        $result = $conn->update('profile:admin', ['name' => 'Updated']);

        $this->assertSame('Updated', $result['name']);
    }

    public function testDeleteSendsRequest(): void
    {
        $client = new MockHttpClient([
            $this->mockSignin(),
            new JsonMockResponse(['result' => null]),
        ]);

        $conn = $this->createConnection($client);
        $conn->delete('profile:admin');

        $this->assertSame(2, $client->getRequestsCount());
    }

    public function testPaginateReturnsPaginatedResult(): void
    {
        $client = new MockHttpClient([
            $this->mockSignin(),
            new JsonMockResponse(['result' => [
                ['result' => [['count' => 50]], 'status' => 'OK'],
                ['result' => [['id' => '1'], ['id' => '2']], 'status' => 'OK'],
            ]]),
        ]);

        $conn = $this->createConnection($client);
        $result = $conn->paginate('SELECT * FROM profile ORDER BY created_at DESC', 1, 20);

        $this->assertInstanceOf(PaginatedResult::class, $result);
        $this->assertSame(50, $result->total);
        $this->assertSame(1, $result->page);
        $this->assertSame(3, $result->pages);
        $this->assertCount(2, $result->items);
    }

    public function testAuthenticationFailureThrowsException(): void
    {
        $client = new MockHttpClient([
            new JsonMockResponse(['error' => ['message' => 'Invalid credentials']]),
        ]);

        $conn = $this->createConnection($client);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Invalid credentials');
        $conn->fetchAll('SELECT * FROM profile');
    }

    public function testQueryErrorThrowsQueryException(): void
    {
        $client = new MockHttpClient([
            $this->mockSignin(),
            new JsonMockResponse(['error' => ['message' => 'Parse error']]),
        ]);

        $conn = $this->createConnection($client);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('Parse error');
        $conn->fetchAll('INVALID SQL');
    }

    public function testLazyAuthenticationOnlySignsInOnce(): void
    {
        $client = new MockHttpClient([
            $this->mockSignin(),
            new JsonMockResponse(['result' => [['result' => [], 'status' => 'OK']]]),
            new JsonMockResponse(['result' => [['result' => [], 'status' => 'OK']]]),
        ]);

        $conn = $this->createConnection($client);
        $conn->fetchAll('SELECT 1');
        $conn->fetchAll('SELECT 2');

        // 1 signin + 2 queries = 3 requests
        $this->assertSame(3, $client->getRequestsCount());
    }

    public function testTransactionalCommitsOnSuccess(): void
    {
        $client = new MockHttpClient([
            $this->mockSignin(),
            new JsonMockResponse(['result' => [['result' => null, 'status' => 'OK']]]), // BEGIN
            new JsonMockResponse(['result' => [['result' => [['id' => '1']], 'status' => 'OK']]]), // query
            new JsonMockResponse(['result' => [['result' => null, 'status' => 'OK']]]), // COMMIT
        ]);

        $conn = $this->createConnection($client);
        $result = $conn->transactional(function (Connection $conn) {
            return $conn->fetchAll('SELECT * FROM test');
        });

        $this->assertCount(1, $result);
        $this->assertSame(4, $client->getRequestsCount()); // signin + BEGIN + query + COMMIT
    }

    public function testTransactionalRollsBackOnException(): void
    {
        $client = new MockHttpClient([
            $this->mockSignin(),
            new JsonMockResponse(['result' => [['result' => null, 'status' => 'OK']]]), // BEGIN
            new JsonMockResponse(['result' => [['result' => null, 'status' => 'OK']]]), // CANCEL
        ]);

        $conn = $this->createConnection($client);

        $this->expectException(\RuntimeException::class);
        $conn->transactional(function () {
            throw new \RuntimeException('Something failed');
        });
    }
}
