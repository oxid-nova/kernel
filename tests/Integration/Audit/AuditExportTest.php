<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Audit;

use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Contract;
use OxidNova\Kernel\Tests\Support\Certificate;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use OxidNova\PlatformContracts\Api\MerchantApi;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * The audit log can be exported as NDJSON, with a command of the runtime and with the operation
 * "exportAuditLog" (story H-3; owner decision 2026-12-18; architecture document, section 16.3.3 rule 13).
 */
final class AuditExportTest extends TestCase
{
    private Api $api;
    private Certificate $certificate;
    private string $token;

    protected function setUp(): void
    {
        $this->api = Api::boot();
        $this->certificate = $this->api->client('auditor', 'audit:read', 'plugins:read');
        $this->token = $this->api->token('auditor', $this->certificate);
    }

    protected function tearDown(): void
    {
        // PHPUnit keeps each test object until the end of the run: the kernel of a test must not stay with it.
        unset($this->api);
    }

    public function testExportGivesOneLineOfTheContractForEachEntryOldestFirst(): void
    {
        $this->api->send('GET', '/v1/plugins', $this->certificate, $this->token);
        $this->api->send('GET', '/v1/plugins/no-such-plugin', $this->certificate, $this->token);

        $response = $this->export();

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertStringStartsWith('application/x-ndjson', (string) $response->headers->get('Content-Type'));
        $entries = self::entriesOf($response);
        self::assertSame(['createToken', 'listPlugins', 'getPlugin'], array_column($entries, 'operation'));
        self::assertSame([200, 200, 404], array_column($entries, 'status'));
        self::assertSame('auditor', $entries[1]['client_id']);
        self::assertFalse($response->headers->has('X-Next-Cursor'));
        $contract = MerchantApi::version1();
        foreach (explode("\n", trim((string) $response->getContent())) as $line) {
            self::assertSame([], $contract->responseErrors('exportAuditLog', 200, json_decode($line, false)));
        }
    }

    public function testExportHoldsNoTokenValueAndNoCertificate(): void
    {
        $text = (string) $this->export()->getContent();

        self::assertStringNotContainsString($this->token, $text);
        self::assertStringNotContainsString(hash('sha256', $this->token), $text);
        self::assertStringNotContainsString($this->certificate->fingerprint, $text);
    }

    public function testExportIsReadInPages(): void
    {
        for ($call = 0; $call < 4; $call++) {
            $this->api->send('GET', '/v1/plugins', $this->certificate, $this->token);
        }
        $rows = TestDatabase::rows('SELECT request_id FROM kernel_audit_log ORDER BY id');
        $expected = array_column($rows, 'request_id');

        [$read, $cursor, $pages] = [[], null, 0];
        do {
            $response = $this->export(['limit' => '2'] + ($cursor === null ? [] : ['cursor' => $cursor]));
            $page = self::requestIdsOf($response);
            self::assertLessThanOrEqual(2, count($page));
            $read = [...$read, ...$page];
            $cursor = $response->headers->get('X-Next-Cursor');
            $pages++;
        } while ($cursor !== null && $pages < 10);

        // The export calls of this loop are entries too: the first five are the calls before the loop.
        self::assertCount(5, $expected);
        self::assertSame($expected, array_slice($read, 0, 5));
        self::assertSame($read, array_values(array_unique($read)));
    }

    public function testExportStartsAtTheGivenTime(): void
    {
        TestDatabase::execute("UPDATE kernel_audit_log SET occurred_at = '2026-01-01 10:00:00'");
        $this->api->send('GET', '/v1/plugins', $this->certificate, $this->token);

        $entries = self::entriesOf($this->export(['since' => '2026-06-01T00:00:00+02:00']));

        self::assertSame(['listPlugins'], array_column($entries, 'operation'));
        self::assertIsString($entries[0]['occurred_at']);
        self::assertStringEndsWith('+00:00', $entries[0]['occurred_at']);
    }

    /**
     * A parameter that the contract refuses is a bad request (400), as for each operation of the API.
     *
     * @param array<string, string> $query
     */
    #[DataProvider('queriesThatAreNotValid')]
    public function testQueryThatIsNotValidIsRefused(array $query): void
    {
        $response = $this->export($query);

        self::assertSame(400, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame('', Contract::problemErrors($response));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function queriesThatAreNotValid(): iterable
    {
        yield 'limit 0' => [['limit' => '0']];
        yield 'limit above the maximum' => [['limit' => '501']];
        yield 'limit that is no number' => [['limit' => 'all']];
        yield 'cursor that the platform did not give' => [['cursor' => 'x']];
        yield 'time without a zone' => [['since' => '2026-06-01 00:00:00']];
        yield 'no time' => [['since' => 'yesterday']];
    }

    public function testClientWithoutTheScopeGetsNoExport(): void
    {
        $certificate = $this->api->client('erp', 'plugins:read');
        $token = $this->api->token('erp', $certificate);

        $response = $this->api->send('GET', '/v1/audit-log', $certificate, $token);

        self::assertSame(403, $response->getStatusCode());
    }

    public function testCommandWritesTheSameLines(): void
    {
        $this->api->send('GET', '/v1/plugins', $this->certificate, $this->token);

        $output = $this->api->console(['command' => 'audit:export']);

        $operations = array_map(
            static fn (string $line): mixed => ((array) json_decode($line, true))['operation'] ?? null,
            explode("\n", trim($output)),
        );
        self::assertSame(['createToken', 'listPlugins'], $operations);
    }

    public function testCommandWritesAllEntriesAlsoWhenTheyAreMoreThanOnePage(): void
    {
        $time = gmdate('Y-m-d H:i:s');
        $rows = implode(', ', array_map(
            static fn (): string => sprintf("('%s', 200, '%s')", bin2hex(random_bytes(16)), $time),
            array_fill(0, 1200, null),
        ));
        TestDatabase::execute('INSERT INTO kernel_audit_log (request_id, status, occurred_at) VALUES ' . $rows);

        $output = $this->api->console(['command' => 'audit:export']);

        self::assertCount(1201, explode("\n", trim($output)));
    }

    public function testCommandStartsAtTheGivenTime(): void
    {
        TestDatabase::execute("UPDATE kernel_audit_log SET occurred_at = '2026-01-01 10:00:00'");

        $output = $this->api->console(['command' => 'audit:export', '--since' => '2026-06-01T00:00:00Z']);

        self::assertSame('', trim($output));
    }

    /**
     * @param array<string, string> $query
     */
    private function export(array $query = []): Response
    {
        $path = '/v1/audit-log' . ($query === [] ? '' : '?' . http_build_query($query));

        return $this->api->send('GET', $path, $this->certificate, $this->token);
    }

    /**
     * @return list<array<mixed>>
     */
    private static function entriesOf(Response $response): array
    {
        $content = trim((string) $response->getContent());
        $lines = $content === '' ? [] : explode("\n", $content);

        return array_map(static fn (string $line): array => (array) json_decode($line, true), $lines);
    }

    /**
     * @return list<string>
     */
    private static function requestIdsOf(Response $response): array
    {
        return array_values(array_filter(array_column(self::entriesOf($response), 'request_id'), is_string(...)));
    }
}
