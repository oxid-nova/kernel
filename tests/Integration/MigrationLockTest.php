<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration;

use OxidNova\Kernel\Tests\Support\ConsoleProcess;
use OxidNova\Kernel\Tests\Support\FixtureProject;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

/**
 * Several platform nodes can start at the same time on one database. Only one of them applies the
 * migrations; the others wait and then find them applied (requirements review after sprint 05, finding F-2).
 */
final class MigrationLockTest extends TestCase
{
    private const int NODES = 4;

    public function testNodesThatStartAtTheSameTimeOnAnEmptyDatabaseAllStart(): void
    {
        TestDatabase::reset();
        $nodes = [];
        for ($node = 0; $node < self::NODES; $node++) {
            $nodes[] = ConsoleProcess::start(FixtureProject::create(), 'kernel:migrate');
        }

        $exitCodes = array_map(static fn (ConsoleProcess $node): int => $node->wait(), $nodes);
        $output = implode('', array_map(static fn (ConsoleProcess $node): string => $node->output(), $nodes));

        self::assertSame(array_fill(0, self::NODES, 0), $exitCodes, $output);
        self::assertSame(self::NODES - 1, substr_count($output, '0 migrations applied.'), $output);
        $versions = array_column(TestDatabase::rows('SELECT version FROM kernel_migration_versions'), 'version');
        self::assertSame(array_unique($versions), $versions);
    }
}
