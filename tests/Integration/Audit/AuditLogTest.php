<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Audit;

use OxidNova\Kernel\Tests\Integration\Plugin\RegisterPluginTest;
use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

/**
 * The audit log holds one entry for each API call, with identifiers only (section 16.3.3 rule 13).
 */
final class AuditLogTest extends TestCase
{
    private const array COLUMNS = ['id', 'request_id', 'client_id', 'token_id', 'operation', 'status', 'occurred_at'];

    public function testEachCallIsOneEntryWithTheClientTheTokenAndTheStatus(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:read', 'plugins:write');
        $token = $api->token('erp', $certificate);

        $created = $api->send('POST', '/v1/plugins', $certificate, $token, RegisterPluginTest::PLUGIN);
        $api->send('GET', '/v1/plugins', $certificate, $token);

        $entries = self::entries();
        self::assertSame(['createToken', 'registerPlugin', 'listPlugins'], array_column($entries, 'operation'));
        self::assertSame([200, 201, 200], array_map(intval(...), array_column($entries, 'status')));
        self::assertSame(['erp', 'erp', 'erp'], array_column($entries, 'client_id'));
        self::assertNull($entries[0]['token_id']);
        self::assertNotNull($entries[1]['token_id']);
        self::assertSame($entries[1]['token_id'], $entries[2]['token_id']);
        self::assertSame($created->headers->get('X-Request-Id'), $entries[1]['request_id']);
        self::assertCount(3, array_unique(array_column($entries, 'request_id')));
    }

    public function testEntryHoldsIdentifiersOnly(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');
        $token = $api->token('erp', $certificate);
        $api->send('POST', '/v1/plugins', $certificate, $token, RegisterPluginTest::PLUGIN);

        $entries = self::entries();
        $text = (string) json_encode($entries);

        self::assertSame(self::COLUMNS, array_keys($entries[0]));
        self::assertStringNotContainsString($token, $text);
        self::assertStringNotContainsString(hash('sha256', $token), $text);
        self::assertStringNotContainsString($certificate->fingerprint, $text);
        self::assertStringNotContainsString('acme/erp-connector', $text);
    }

    public function testRefusedCallIsAnEntryToo(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');
        $token = $api->token('erp', $certificate);

        $api->send('GET', '/v1/plugins', $certificate);
        $api->send('GET', '/v1/plugins', $certificate, $token);
        $api->send('GET', '/v1/no-such-path', $certificate, $token);

        $entries = array_slice(self::entries(), 1);
        self::assertSame([401, 403, 404], array_map(intval(...), array_column($entries, 'status')));
        self::assertSame(['listPlugins', 'listPlugins', null], array_column($entries, 'operation'));
        self::assertSame([null, 'erp', null], array_column($entries, 'client_id'));
    }

    public function testHealthCheckIsNotAnApiCallOfAClient(): void
    {
        $api = Api::boot();

        $api->send('GET', '/v1/health');

        self::assertSame([], self::entries());
    }

    public function testCallFailsWhenItsEntryCannotBeWritten(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:read');
        $token = $api->token('erp', $certificate);
        $connection = TestDatabase::connect();
        $connection->executeStatement('DROP TABLE kernel_audit_log');
        $connection->close();

        $response = $api->send('GET', '/v1/plugins', $certificate, $token);

        self::assertSame(500, $response->getStatusCode());
        self::assertStringNotContainsString('"data"', (string) $response->getContent());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function entries(): array
    {
        $connection = TestDatabase::connect();
        $rows = $connection->fetchAllAssociative('SELECT * FROM kernel_audit_log ORDER BY id');
        $connection->close();

        return $rows;
    }
}
