<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Auth;

use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Certificate;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The console command "client:create" is the only way to create a client: the operator runs it in the
 * runtime container.
 */
final class ClientRegistryTest extends TestCase
{
    public function testCommandCreatesAClientWithTheFingerprintOfItsCertificate(): void
    {
        $api = Api::boot();

        $certificate = $api->client('operator', 'plugins:read', 'plugins:write');

        $rows = self::clients();
        self::assertCount(1, $rows);
        self::assertSame('operator', $rows[0]['id']);
        self::assertSame($certificate->fingerprint, $rows[0]['certificate_fingerprint']);
        self::assertSame(['plugins:read', 'plugins:write'], json_decode((string) $rows[0]['scopes'], true));
        self::assertStringNotContainsString('CERTIFICATE', (string) json_encode($rows));
    }

    public function testSecondClientWithTheSameIdIsRefused(): void
    {
        $api = Api::boot();
        $api->client('operator', 'plugins:read');

        $this->expectException(RuntimeException::class);

        $api->client('operator', 'plugins:write');
    }

    public function testCertificateOfAnExistingClientIsRefusedForASecondClient(): void
    {
        $api = Api::boot();
        $certificate = $api->client('operator', 'plugins:read');

        try {
            $api->console(['command' => 'client:create', 'client-id' => 'second', 'certificate' => $certificate->file]);
            self::fail('Two clients have one certificate.');
        } catch (RuntimeException) {
            self::assertCount(1, self::clients());
        }
    }

    public function testScopeThatTheContractDoesNotKnowIsRefused(): void
    {
        $api = Api::boot();

        try {
            $api->client('operator', 'plugins:invented');
            self::fail('A client has a scope that the contract does not know.');
        } catch (RuntimeException $failure) {
            self::assertStringContainsString('plugins:invented', $failure->getMessage());
            self::assertCount(0, self::clients());
        }
    }

    public function testFileThatIsNotACertificateIsRefused(): void
    {
        $api = Api::boot();
        $file = sys_get_temp_dir() . '/oxid-nova-not-a-certificate-' . bin2hex(random_bytes(4));
        file_put_contents($file, 'not a certificate');

        $this->expectException(RuntimeException::class);

        $api->console(['command' => 'client:create', 'client-id' => 'operator', 'certificate' => $file]);
    }

    public function testClientCanUseItsCertificateAfterTheCommand(): void
    {
        $api = Api::boot();
        $certificate = $api->client('operator', 'plugins:read');

        self::assertSame(200, $api->requestToken('operator', $certificate)->getStatusCode());
        self::assertSame(401, $api->requestToken('operator', Certificate::selfSigned('operator'))->getStatusCode());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function clients(): array
    {
        $connection = TestDatabase::connect();
        $rows = $connection->fetchAllAssociative('SELECT * FROM kernel_clients');
        $connection->close();

        return $rows;
    }
}
