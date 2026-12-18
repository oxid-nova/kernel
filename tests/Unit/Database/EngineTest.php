<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Unit\Database;

use OxidNova\Kernel\Database\Engine;
use OxidNova\Kernel\Database\UnsupportedDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The DSN selects the engine. The platform supports MySQL from 8.4 and PostgreSQL from 16; each other
 * engine and each older server stops the boot.
 */
final class EngineTest extends TestCase
{
    public function testDsnSelectsTheEngine(): void
    {
        self::assertSame(Engine::MySql, Engine::fromDsn('mysql://nova:nova@db:3306/nova'));
        self::assertSame(Engine::PostgreSql, Engine::fromDsn('postgresql://nova:nova@db:5432/nova'));
    }

    #[DataProvider('unsupportedDsns')]
    public function testDsnOfAnUnsupportedEngineIsRefused(string $dsn): void
    {
        $this->expectException(UnsupportedDatabase::class);
        $this->expectExceptionMessage('MySQL and PostgreSQL');

        Engine::fromDsn($dsn);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsupportedDsns(): array
    {
        return [
            'MariaDB' => ['mariadb://nova:nova@db:3306/nova'],
            'SQLite' => ['sqlite:///var/data.db'],
            'SQL Server' => ['sqlsrv://nova:nova@db/nova'],
            'no scheme' => ['nova:nova@db/nova'],
            'empty' => [''],
        ];
    }

    public function testRefusedDsnDoesNotShowItsPassword(): void
    {
        try {
            Engine::fromDsn('mariadb://nova:s3cret-value@db:3306/nova');
            self::fail('The DSN was accepted.');
        } catch (UnsupportedDatabase $refused) {
            self::assertStringNotContainsString('s3cret-value', $refused->getMessage());
        }
    }

    #[DataProvider('serverVersions')]
    public function testServerVersion(Engine $engine, string $serverVersion, bool $supported): void
    {
        if (!$supported) {
            $this->expectException(UnsupportedDatabase::class);
        }

        $engine->assertSupports($serverVersion);

        self::assertTrue($supported);
    }

    /**
     * @return array<string, array{Engine, string, bool}>
     */
    public static function serverVersions(): array
    {
        return [
            'MySQL 8.4' => [Engine::MySql, '8.4.3', true],
            'MySQL 9' => [Engine::MySql, '9.1.0', true],
            'MySQL 8.0' => [Engine::MySql, '8.0.40', false],
            'MariaDB behind a MySQL DSN' => [Engine::MySql, '11.4.2-MariaDB-ubu2404', false],
            'PostgreSQL 16' => [Engine::PostgreSql, '16.4 (Debian 16.4-1.pgdg120+1)', true],
            'PostgreSQL 17' => [Engine::PostgreSql, '17.2', true],
            'PostgreSQL 15' => [Engine::PostgreSql, '15.8', false],
        ];
    }

    /**
     * Each engine needs its own form of the ORDER BY to read an index on a column that is NULL in the
     * wanted rows (found by the benchmarks of sprint 06 and by FanOutTest).
     */
    public function testOrderOfTheRowsWithAnUnsetColumnHasTheFormOfTheEngine(): void
    {
        self::assertSame('created_at, id', Engine::MySql->orderOfUnset('sent_at', 'created_at, id'));
        self::assertSame('sent_at, created_at, id', Engine::PostgreSql->orderOfUnset('sent_at', 'created_at, id'));
    }
}
