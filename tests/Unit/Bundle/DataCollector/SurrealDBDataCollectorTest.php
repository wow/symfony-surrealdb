<?php

declare(strict_types=1);

namespace Wow\SurrealDB\Tests\Unit\Bundle\DataCollector;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Wow\SurrealDB\Bundle\DataCollector\SurrealDBDataCollector;

final class SurrealDBDataCollectorTest extends TestCase
{
    public function testAddQueryAccumulatesEntries(): void
    {
        $collector = new SurrealDBDataCollector();

        $collector->addQuery('SELECT * FROM user', [], 0.005, 'default');
        $collector->addQuery('SELECT * FROM post', ['author' => 'a'], 0.010, 'analytics');

        $collector->collect(new Request(), new Response());

        self::assertCount(2, $collector->getQueries());
    }

    public function testCollectPopulatesData(): void
    {
        $collector = new SurrealDBDataCollector();

        $collector->addQuery('SELECT * FROM user', [], 0.005, 'default');
        $collector->addQuery('INSERT INTO post', ['title' => 'Hi'], 0.010, 'default');

        $collector->collect(new Request(), new Response());

        self::assertSame(2, $collector->getQueryCount());
        self::assertEqualsWithDelta(0.015, $collector->getTotalTime(), 0.0001);

        $queries = $collector->getQueries();
        self::assertSame('SELECT * FROM user', $queries[0]['sql']);
        self::assertSame('default', $queries[0]['connection']);
        self::assertSame('default', $queries[1]['connection']);
    }

    public function testConnectionNameDefaultsToDefault(): void
    {
        $collector = new SurrealDBDataCollector();

        $collector->addQuery('SELECT 1', [], 0.001);

        $collector->collect(new Request(), new Response());

        self::assertSame('default', $collector->getQueries()[0]['connection']);
    }

    public function testResetClearsDataAndQueries(): void
    {
        $collector = new SurrealDBDataCollector();

        $collector->addQuery('SELECT * FROM user', [], 0.005, 'default');
        $collector->collect(new Request(), new Response());

        self::assertSame(1, $collector->getQueryCount());

        $collector->reset();

        // After reset, data should be empty
        self::assertSame(0, $collector->getQueryCount());
        self::assertSame(0.0, $collector->getTotalTime());
        self::assertSame([], $collector->getQueries());

        // New collect after reset should also be empty
        $collector->collect(new Request(), new Response());
        self::assertSame(0, $collector->getQueryCount());
    }

    public function testGettersReturnDefaultsBeforeCollect(): void
    {
        $collector = new SurrealDBDataCollector();

        self::assertSame(0, $collector->getQueryCount());
        self::assertSame(0.0, $collector->getTotalTime());
        self::assertSame([], $collector->getQueries());
    }

    public function testGetName(): void
    {
        $collector = new SurrealDBDataCollector();

        self::assertSame('surrealdb', $collector->getName());
    }

    public function testGetTemplate(): void
    {
        self::assertSame('@SurrealDB/Collector/surrealdb.html.twig', SurrealDBDataCollector::getTemplate());
    }
}
