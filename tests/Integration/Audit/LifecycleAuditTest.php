<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Audit;

use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Operator;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

/**
 * The platform records each change of a plugin state in the audit log, with the client and the time
 * (section 9.6.4 rule 8).
 */
final class LifecycleAuditTest extends TestCase
{
    private const string ENTRIES = 'SELECT operation, plugin_id, client_id, status FROM kernel_audit_log'
        . ' WHERE plugin_id IS NOT NULL ORDER BY id';

    public function testEachStateChangeHasAnEntryWithThePluginAndTheClient(): void
    {
        $operator = Operator::of(Api::boot());

        $id = $operator->register();
        $operator->enable($id);
        $operator->disable($id);
        $operator->uninstall($id);

        $entry = static fn (string $operation, int $status): array => [
            'operation' => $operation,
            'plugin_id' => $id,
            'client_id' => Operator::CLIENT,
            'status' => $status,
        ];
        self::assertSame([
            $entry('registerPlugin', 201),
            $entry('enablePlugin', 200),
            $entry('disablePlugin', 200),
            $entry('uninstallPlugin', 204),
        ], TestDatabase::rows(self::ENTRIES));
    }

    public function testRefusedStateChangeHasAnEntry(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();

        $operator->disable($id);

        $entries = TestDatabase::rows(self::ENTRIES);
        self::assertSame(['disablePlugin', 409], [$entries[1]['operation'], $entries[1]['status']]);
    }

    public function testEntryHasTheTimeOfTheChange(): void
    {
        $operator = Operator::of(Api::boot());
        $operator->enable($operator->register());

        $times = TestDatabase::rows('SELECT occurred_at FROM kernel_audit_log WHERE plugin_id IS NOT NULL');

        self::assertCount(2, $times);
        foreach ($times as $time) {
            self::assertEqualsWithDelta(time(), strtotime($time['occurred_at'] . ' UTC'), 60);
        }
    }

    public function testEntryHoldsIdentifiersOnly(): void
    {
        $operator = Operator::of(Api::boot());
        $operator->enable($operator->register());

        $entry = TestDatabase::rows('SELECT * FROM kernel_audit_log WHERE plugin_id IS NOT NULL')[0];

        self::assertSame(
            ['id', 'request_id', 'client_id', 'token_id', 'operation', 'status', 'occurred_at', 'plugin_id'],
            array_keys($entry),
        );
    }
}
