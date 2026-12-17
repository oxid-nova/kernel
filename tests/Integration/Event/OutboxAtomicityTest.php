<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Event;

use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Contract;
use OxidNova\Kernel\Tests\Support\Events;
use OxidNova\Kernel\Tests\Support\Operator;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

/**
 * The state change, its event and its audit entry are saved in one database transaction (architecture
 * document, section 17.2; section 9.6.4 rule 8): all three, or none.
 */
final class OutboxAtomicityTest extends TestCase
{
    public function testStateChangeThatRollsBackLeavesNoEvent(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();
        TestDatabase::execute('DROP TABLE kernel_audit_log');

        $response = $operator->enable($id);

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('', Contract::problemErrors($response));
        self::assertCount(1, Events::inMessengerTable(), 'Only the event of the registration.');
        self::assertSame(['installed'], array_column(TestDatabase::rows('SELECT state FROM kernel_plugins'), 'state'));
    }

    public function testEventThatCannotBeSavedLeavesNoStateChange(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();
        TestDatabase::execute('DROP TABLE kernel_messages');

        $response = $operator->enable($id);

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('', Contract::problemErrors($response));
        self::assertSame(['installed'], array_column(TestDatabase::rows('SELECT state FROM kernel_plugins'), 'state'));
    }

    public function testFailedStateChangeStillHasItsAuditEntry(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();
        TestDatabase::execute('DROP TABLE kernel_messages');

        $operator->enable($id);

        $entries = TestDatabase::rows(
            "SELECT status, plugin_id FROM kernel_audit_log WHERE operation = 'enablePlugin'",
        );
        self::assertSame([['status' => 500, 'plugin_id' => $id]], $entries);
    }

    public function testUninstallThatRollsBackKeepsThePluginAndItsClient(): void
    {
        $api = Api::boot();
        $operator = Operator::of($api);
        $id = $operator->register();
        $api->pluginClient('erp', 'acme/erp-connector', 'catalog:read');
        TestDatabase::execute('DROP TABLE kernel_audit_log');

        $response = $operator->uninstall($id);

        self::assertSame(500, $response->getStatusCode());
        self::assertCount(1, TestDatabase::rows('SELECT id FROM kernel_plugins'));
        self::assertCount(1, TestDatabase::rows("SELECT id FROM kernel_clients WHERE id = 'erp'"));
        self::assertCount(1, Events::inMessengerTable());
    }
}
