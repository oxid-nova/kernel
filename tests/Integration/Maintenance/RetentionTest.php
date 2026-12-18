<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Maintenance;

use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\ConsoleProcess;
use OxidNova\Kernel\Tests\Support\Environment;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use OxidNova\Kernel\Tests\Support\Workbench;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the tokens, of the idempotency keys and of the audit log stop to grow (stories H-2 and H-3;
 * requirements review after sprint 05, finding F-13). Owner decisions 2026-12-18: a token is removed 24 hours
 * after its end, an idempotency key 24 hours after its request, an audit entry after 400 days.
 */
final class RetentionTest extends TestCase
{
    private const int HOUR = 3600;
    private const int DAY = 86_400;
    private const int BATCH = 1000;

    private Api $api;

    protected function setUp(): void
    {
        Environment::set(Environment::WITHOUT_MTLS, '1');
        $this->api = Api::boot();
        $this->api->client('erp', 'plugins:read');
    }

    protected function tearDown(): void
    {
        Environment::restore();
        // PHPUnit keeps each test object until the end of the run: the kernel of a test must not stay with it.
        unset($this->api);
    }

    public function testTokenIsRemovedADayAfterItsEnd(): void
    {
        self::tokens(2, expiredBefore: 25 * self::HOUR);
        self::tokens(3, expiredBefore: 23 * self::HOUR);
        self::tokens(4, expiredBefore: -self::HOUR);

        $removed = Workbench::open()->retention()->run();

        self::assertSame(2, $removed);
        self::assertSame(7, self::rowsIn('kernel_tokens'));
    }

    public function testIdempotencyKeyIsRemovedADayAfterItsRequest(): void
    {
        self::idempotencyKeys(2, createdBefore: 25 * self::HOUR);
        self::idempotencyKeys(3, createdBefore: 23 * self::HOUR);

        $removed = Workbench::open()->retention()->run();

        self::assertSame(2, $removed);
        self::assertSame(3, self::rowsIn('kernel_idempotency_keys'));
    }

    public function testAuditEntryIsRemovedAfterFourHundredDays(): void
    {
        self::auditEntries(2, before: 401 * self::DAY);
        self::auditEntries(3, before: 399 * self::DAY);

        $removed = Workbench::open()->retention()->run();

        self::assertSame(2, $removed);
        self::assertSame(3, self::rowsIn('kernel_audit_log'));
    }

    /**
     * One statement removes one batch at most, so that no statement holds many locks.
     */
    public function testOneRunRemovesOneBatchOfEachTableAtMost(): void
    {
        self::tokens(self::BATCH + 200, expiredBefore: 2 * self::DAY);
        self::idempotencyKeys(self::BATCH + 100, createdBefore: 2 * self::DAY);
        self::auditEntries(self::BATCH + 300, before: 500 * self::DAY);
        $retention = Workbench::open()->retention();

        self::assertSame(3 * self::BATCH, $retention->run());
        self::assertSame(600, $retention->run());
        self::assertSame(0, $retention->run());
    }

    /**
     * Budget of the sprint: a cleanup holds no lock longer than 100 ms. One run is three statements that
     * remove rows; the whole run must stay under the budget on a table with rows that stay.
     */
    public function testOneRunOnFullTablesStaysInTheBudget(): void
    {
        self::tokens(5 * self::BATCH, expiredBefore: -self::HOUR);
        self::auditEntries(20 * self::BATCH, before: self::DAY);
        self::tokens(self::BATCH, expiredBefore: 2 * self::DAY);
        self::idempotencyKeys(self::BATCH, createdBefore: 2 * self::DAY);
        self::auditEntries(self::BATCH, before: 500 * self::DAY);
        $retention = Workbench::open()->retention();
        $retention->run();
        self::tokens(self::BATCH, expiredBefore: 2 * self::DAY);
        self::idempotencyKeys(self::BATCH, createdBefore: 2 * self::DAY);
        self::auditEntries(self::BATCH, before: 500 * self::DAY);

        $start = hrtime(true);
        $removed = $retention->run();
        $milliseconds = (hrtime(true) - $start) / 1_000_000;

        self::assertSame(3 * self::BATCH, $removed);
        self::assertLessThan(100.0, $milliseconds);
    }

    /**
     * @param list<string> $columns
     */
    #[DataProvider('timeColumns')]
    public function testTimeColumnOfTheCleanupHasAnIndex(string $table, array $columns): void
    {
        $connection = TestDatabase::connect();
        $indexed = [];
        foreach ($connection->createSchemaManager()->listTableIndexes($table) as $index) {
            $indexed[] = $index->getColumns();
        }
        $connection->close();

        self::assertContains($columns, $indexed);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function timeColumns(): iterable
    {
        yield 'tokens' => ['kernel_tokens', ['expires_at']];
        yield 'idempotency keys' => ['kernel_idempotency_keys', ['created_at']];
        yield 'audit log' => ['kernel_audit_log', ['occurred_at']];
    }

    public function testDeliveryWorkerRunsTheCleanup(): void
    {
        self::tokens(3, expiredBefore: 2 * self::DAY);
        self::idempotencyKeys(3, createdBefore: 2 * self::DAY);
        self::auditEntries(3, before: 500 * self::DAY);

        $worker = $this->api->worker('events:deliver');
        $isRemoved = ConsoleProcess::until(static fn (): bool => self::rowsIn('kernel_tokens')
            + self::rowsIn('kernel_idempotency_keys') + self::rowsIn('kernel_audit_log') === 0);
        $exitCode = $worker->stop();

        self::assertTrue($isRemoved, $worker->output());
        self::assertSame(0, $exitCode, $worker->output());
    }

    private static function tokens(int $count, int $expiredBefore): void
    {
        $end = self::time($expiredBefore);
        $row = static fn (): string => sprintf(
            "('%s', '%s', 'erp', '[]', '%s', '%s')",
            bin2hex(random_bytes(16)),
            bin2hex(random_bytes(32)),
            $end,
            $end,
        );
        self::insert('kernel_tokens (id, token_hash, client_id, scopes, expires_at, created_at)', $count, $row);
    }

    private static function idempotencyKeys(int $count, int $createdBefore): void
    {
        $created = self::time($createdBefore);
        $row = static fn (): string => sprintf(
            "('erp', 'enablePlugin', '%s', '%s', 200, '{}', '%s')",
            bin2hex(random_bytes(16)),
            bin2hex(random_bytes(32)),
            $created,
        );
        $columns = '(client_id, operation, idempotency_key, request_hash, status, body, created_at)';
        self::insert('kernel_idempotency_keys ' . $columns, $count, $row);
    }

    private static function auditEntries(int $count, int $before): void
    {
        $occurred = self::time($before);
        $row = static fn (): string => sprintf("('%s', 'erp', 200, '%s')", bin2hex(random_bytes(16)), $occurred);
        self::insert('kernel_audit_log (request_id, client_id, status, occurred_at)', $count, $row);
    }

    /**
     * @param callable(): string $row
     */
    private static function insert(string $target, int $count, callable $row): void
    {
        foreach (array_chunk(array_fill(0, $count, null), self::BATCH) as $chunk) {
            $rows = implode(', ', array_map(static fn (): string => $row(), $chunk));
            TestDatabase::execute('INSERT INTO ' . $target . ' VALUES ' . $rows);
        }
    }

    private static function time(int $secondsBefore): string
    {
        return gmdate('Y-m-d H:i:s', time() - $secondsBefore);
    }

    private static function rowsIn(string $table): int
    {
        return (int) TestDatabase::rows('SELECT COUNT(*) AS n FROM ' . $table)[0]['n'];
    }
}
