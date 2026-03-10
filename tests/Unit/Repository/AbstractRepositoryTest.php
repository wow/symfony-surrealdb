<?php

declare(strict_types=1);

namespace Wow\SurrealDB\Tests\Unit\Repository;

use PHPUnit\Framework\TestCase;
use Wow\SurrealDB\Client\ConnectionInterface;
use Wow\SurrealDB\Repository\AbstractRepository;

class AbstractRepositoryTest extends TestCase
{
    private function createRepo(ConnectionInterface $connection): AbstractRepository
    {
        return new class($connection) extends AbstractRepository {
            protected function getTableName(): string
            {
                return 'profile';
            }
        };
    }

    public function testFindDelegatesToFetchOne(): void
    {
        $row = ['id' => 'profile:admin', 'email' => 'admin@test.com'];

        $conn = $this->createMock(ConnectionInterface::class);
        $conn->expects($this->once())
            ->method('fetchOne')
            ->with(
                'SELECT * FROM type::record("profile", $id) LIMIT 1',
                ['id' => 'admin'],
            )
            ->willReturn($row);

        $result = $this->createRepo($conn)->find('admin');

        $this->assertSame('admin@test.com', $result['email']);
    }

    public function testFindReturnsNullWhenNotFound(): void
    {
        $conn = $this->createStub(ConnectionInterface::class);
        $conn->method('fetchOne')->willReturn(null);

        $this->assertNull($this->createRepo($conn)->find('nonexistent'));
    }

    public function testInsertDelegatesToConnection(): void
    {
        $data = ['email' => 'new@test.com'];
        $created = ['id' => 'profile:abc', 'email' => 'new@test.com'];

        $conn = $this->createMock(ConnectionInterface::class);
        $conn->expects($this->once())
            ->method('insert')
            ->with('profile', $data)
            ->willReturn($created);

        $result = $this->createRepo($conn)->insert($data);

        $this->assertSame('new@test.com', $result['email']);
    }

    public function testUpdateDelegatesToConnection(): void
    {
        $data = ['name' => 'Updated'];

        $conn = $this->createMock(ConnectionInterface::class);
        $conn->expects($this->once())
            ->method('update')
            ->with('profile:admin', $data)
            ->willReturn(['id' => 'profile:admin', 'name' => 'Updated']);

        $this->createRepo($conn)->update('admin', $data);
    }

    public function testDeleteDelegatesToConnection(): void
    {
        $conn = $this->createMock(ConnectionInterface::class);
        $conn->expects($this->once())
            ->method('delete')
            ->with('profile:admin');

        $this->createRepo($conn)->delete('admin');
    }
}
