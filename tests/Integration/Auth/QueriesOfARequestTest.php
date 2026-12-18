<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Auth;

use OxidNova\Kernel\Tests\Fixtures\Module\QueryCounter;
use OxidNova\Kernel\Tests\Fixtures\Module\QueryCountingModule;
use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\FixtureProject;
use OxidNova\Kernel\Tests\Support\Operator;
use PHPUnit\Framework\TestCase;

/**
 * Performance budget of the plugin lifecycle: the check of the plugin state adds no query to a request.
 * A worker that is warm sends three statements for an authenticated call that reads nothing: the check of
 * the connection, the token query and the audit entry.
 */
final class QueriesOfARequestTest extends TestCase
{
    public function testCallOfAPluginClientSendsThreeStatements(): void
    {
        $api = Api::bootProject(FixtureProject::create()->withModule(QueryCountingModule::class));
        $operator = Operator::of($api);
        $operator->enable($operator->register());
        $certificate = $api->pluginClient('erp', 'acme/erp-connector', 'catalog:read');
        $token = $api->token('erp', $certificate);
        QueryCounter::take();

        $response = $api->send('GET', '/v1/products', $certificate, $token);

        self::assertSame(501, $response->getStatusCode());
        $statements = QueryCounter::take();
        self::assertCount(3, $statements, implode("\n", $statements));
        self::assertStringContainsString('kernel_tokens', $statements[1]);
        self::assertStringContainsString('kernel_audit_log', $statements[2]);
    }

    public function testCallOfAClientWithoutAPluginSendsTheSameNumberOfStatements(): void
    {
        $api = Api::bootProject(FixtureProject::create()->withModule(QueryCountingModule::class));
        $certificate = $api->client('reader', 'catalog:read');
        $token = $api->token('reader', $certificate);
        QueryCounter::take();

        $api->send('GET', '/v1/products', $certificate, $token);

        self::assertCount(3, QueryCounter::take());
    }

    /**
     * Performance budget of the outbox: the event adds one statement to the transaction of the state change
     * (sprint 06). The others: the check of the connection, the token query, the read and the write of the
     * plugin, the statement that removes the waiting events of a "discard" subscription (sprint 07), and
     * the audit entry.
     */
    public function testEventOfAStateChangeAddsOneStatement(): void
    {
        $api = Api::bootProject(FixtureProject::create()->withModule(QueryCountingModule::class));
        $operator = Operator::of($api);
        $id = $operator->register();
        QueryCounter::take();

        $response = $operator->enable($id);

        self::assertSame(200, $response->getStatusCode());
        $statements = QueryCounter::take();
        self::assertCount(7, $statements, implode("\n", $statements));
        $ofTheEvent = array_filter($statements, static fn (string $sql): bool => str_contains($sql, 'kernel_messages'));
        self::assertCount(1, $ofTheEvent, implode("\n", $statements));
    }
}
