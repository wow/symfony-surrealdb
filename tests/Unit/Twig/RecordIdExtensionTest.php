<?php

declare(strict_types=1);

namespace Wow\SurrealDB\Tests\Unit\Twig;

use PHPUnit\Framework\TestCase;
use Wow\SurrealDB\Twig\RecordIdExtension;

class RecordIdExtensionTest extends TestCase
{
    private RecordIdExtension $extension;

    protected function setUp(): void
    {
        $this->extension = new RecordIdExtension();
    }

    public function testExtractsIdFromStringRecordId(): void
    {
        $this->assertSame('abc123', $this->extension->extractRecordId('profile:abc123'));
    }

    public function testExtractsIdFromComplexStringRecordId(): void
    {
        $this->assertSame('nested', $this->extension->extractRecordId('table:sub:nested'));
    }

    public function testJoinsIterableRecordId(): void
    {
        $iterable = new \ArrayIterator(['profile', 'abc123']);

        $this->assertSame('profile:abc123', $this->extension->extractRecordId($iterable));
    }

    public function testJoinsArrayRecordId(): void
    {
        $this->assertSame('profile:abc123', $this->extension->extractRecordId(['profile', 'abc123']));
    }

    public function testCastsNonStringToString(): void
    {
        $this->assertSame('42', $this->extension->extractRecordId(42));
    }

    public function testHandlesSimpleStringWithoutColon(): void
    {
        $this->assertSame('abc123', $this->extension->extractRecordId('abc123'));
    }

    public function testRegistersFilter(): void
    {
        $filters = $this->extension->getFilters();

        $this->assertCount(1, $filters);
        $this->assertSame('record_id', $filters[0]->getName());
    }
}
