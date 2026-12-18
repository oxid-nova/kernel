<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Auth;

use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Certificate;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The operator manages an API client with commands of the runtime (story H-6; architecture document,
 * section 16.3.3 rules 5 to 7): disable the client, replace its certificate, revoke its tokens. Each
 * change is an entry of the audit log.
 */
final class ClientManagementTest extends TestCase
{
    private Api $api;
    private Certificate $certificate;
    private string $token;

    protected function setUp(): void
    {
        $this->api = Api::boot();
        $this->certificate = $this->api->client('erp', 'plugins:read');
        $this->token = $this->api->token('erp', $this->certificate);
    }

    protected function tearDown(): void
    {
        // PHPUnit keeps each test object until the end of the run: the kernel of a test must not stay with it.
        unset($this->api);
    }

    public function testNextRequestOfADisabledClientIsRefused(): void
    {
        self::assertSame(200, $this->read($this->certificate, $this->token));

        $output = $this->api->console(['command' => 'client:disable', 'client-id' => 'erp']);

        self::assertStringContainsString('"erp" is disabled', $output);
        self::assertSame(401, $this->read($this->certificate, $this->token));
        self::assertSame(401, $this->api->requestToken('erp', $this->certificate)->getStatusCode());
    }

    public function testDisableOfOneClientLeavesTheOtherClients(): void
    {
        $other = $this->api->client('shop', 'plugins:read');
        $token = $this->api->token('shop', $other);

        $this->api->console(['command' => 'client:disable', 'client-id' => 'erp']);

        self::assertSame(200, $this->read($other, $token));
    }

    public function testNewCertificateReplacesTheOldOne(): void
    {
        $new = Certificate::selfSigned('erp-next');

        $this->api->console(['command' => 'client:certificate', 'client-id' => 'erp', 'certificate' => $new->file]);

        self::assertSame(401, $this->read($this->certificate, $this->token));
        self::assertSame(401, $this->api->requestToken('erp', $this->certificate)->getStatusCode());
        self::assertSame(200, $this->read($new, $this->api->token('erp', $new)));
    }

    /**
     * A token is valid only together with the certificate that the client has now.
     */
    public function testTokenOfTheOldCertificateIsNotValidWithIt(): void
    {
        $new = Certificate::selfSigned('erp-next');
        $this->api->console(['command' => 'client:certificate', 'client-id' => 'erp', 'certificate' => $new->file]);

        self::assertSame(401, $this->read($this->certificate, $this->token));
    }

    public function testCertificateOfAnotherClientIsRefused(): void
    {
        $other = $this->api->client('shop', 'plugins:read');

        $this->expectException(RuntimeException::class);

        $this->api->console(['command' => 'client:certificate', 'client-id' => 'erp', 'certificate' => $other->file]);
    }

    public function testRevokedTokensAreNotValidAndANewTokenIs(): void
    {
        $second = $this->api->token('erp', $this->certificate);

        $output = $this->api->console(['command' => 'client:revoke-tokens', 'client-id' => 'erp']);

        self::assertStringContainsString('2 tokens', $output);
        self::assertSame(401, $this->read($this->certificate, $this->token));
        self::assertSame(401, $this->read($this->certificate, $second));
        self::assertSame(200, $this->read($this->certificate, $this->api->token('erp', $this->certificate)));
    }

    public function testEachChangeIsAnEntryOfTheAuditLog(): void
    {
        $new = Certificate::selfSigned('erp-next');
        TestDatabase::execute('DELETE FROM kernel_audit_log');

        $this->api->console(['command' => 'client:revoke-tokens', 'client-id' => 'erp']);
        $this->api->console(['command' => 'client:certificate', 'client-id' => 'erp', 'certificate' => $new->file]);
        $this->api->console(['command' => 'client:disable', 'client-id' => 'erp']);

        $entries = TestDatabase::rows('SELECT client_id, operation, status FROM kernel_audit_log ORDER BY id');
        self::assertSame(
            ['client:revoke-tokens', 'client:certificate', 'client:disable'],
            array_column($entries, 'operation'),
        );
        self::assertSame(['erp', 'erp', 'erp'], array_column($entries, 'client_id'));
        self::assertSame([0, 0, 0], array_column($entries, 'status'));
        self::assertStringNotContainsString($new->fingerprint, (string) json_encode($entries));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function commands(): iterable
    {
        yield 'disable' => [['command' => 'client:disable']];
        yield 'revoke tokens' => [['command' => 'client:revoke-tokens']];
    }

    /**
     * @param array<string, string> $input
     */
    #[DataProvider('commands')]
    public function testUnknownClientIsAnErrorAndNoEntry(array $input): void
    {
        TestDatabase::execute('DELETE FROM kernel_audit_log');
        try {
            $this->api->console($input + ['client-id' => 'no-such-client']);
            self::fail('The command accepted a client that does not exist.');
        } catch (RuntimeException $failure) {
            self::assertStringContainsString('no-such-client', $failure->getMessage());
        }

        self::assertSame([], TestDatabase::rows('SELECT id FROM kernel_audit_log'));
    }

    private function read(Certificate $certificate, string $token): int
    {
        return $this->api->send('GET', '/v1/plugins', $certificate, $token)->getStatusCode();
    }
}
