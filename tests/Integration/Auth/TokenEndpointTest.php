<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Auth;

use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Certificate;
use OxidNova\Kernel\Tests\Support\Contract;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

/**
 * POST /v1/oauth/token: the client certificate identifies the client; there is no client secret.
 */
final class TokenEndpointTest extends TestCase
{
    public function testKnownClientGetsATokenWithItsPermittedScopes(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:read', 'plugins:write');

        $response = $api->requestToken('erp', $certificate);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame('', Contract::responseErrors('createToken', $response));
        $token = Contract::body($response);
        self::assertSame('Bearer', $token['token_type']);
        self::assertSame(3600, $token['expires_in']);
        self::assertSame('plugins:read plugins:write', $token['scope']);
        self::assertSame('no-store', $response->headers->get('Cache-Control'));
    }

    public function testRequestedScopesLimitTheToken(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:read', 'plugins:write');

        $token = Contract::body($api->requestToken('erp', $certificate, 'plugins:read'));

        self::assertSame('plugins:read', $token['scope']);
    }

    public function testScopeThatTheClientMayNotHaveIsNotGranted(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:read');

        $token = Contract::body($api->requestToken('erp', $certificate, 'plugins:read plugins:write orders:read'));

        self::assertSame('plugins:read', $token['scope']);
    }

    public function testClientIdOfADifferentCertificateIsRefused(): void
    {
        $api = Api::boot();
        $api->client('erp', 'plugins:read');
        $other = $api->client('shop-app', 'plugins:read');

        $response = $api->requestToken('erp', $other);

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('', Contract::problemErrors($response));
        self::assertSame(0, self::tokenCount());
    }

    public function testCertificateThatNoClientOwnsIsRefused(): void
    {
        $api = Api::boot();
        $api->client('erp', 'plugins:read');

        $response = $api->requestToken('erp', Certificate::selfSigned('erp'));

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('', Contract::problemErrors($response));
    }

    public function testRequestWithoutACertificateIsRefused(): void
    {
        $api = Api::boot();
        $api->client('erp', 'plugins:read');

        self::assertSame(401, $api->requestToken('erp', null)->getStatusCode());
    }

    public function testRequestThatIsNotAClientCredentialsRequestIsRefused(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:read');

        $response = $api->send('POST', '/v1/oauth/token', $certificate, null, 'grant_type=password&client_id=erp', [
            'Content-Type' => 'application/x-www-form-urlencoded',
        ]);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('', Contract::problemErrors($response));
        self::assertSame(0, self::tokenCount());
    }

    public function testDatabaseHoldsOnlyTheHashOfTheToken(): void
    {
        $api = Api::boot();
        $token = $api->token('erp', $api->client('erp', 'plugins:read'));

        $connection = TestDatabase::connect();
        $rows = $connection->fetchAllAssociative('SELECT * FROM kernel_tokens');
        $connection->close();

        self::assertCount(1, $rows);
        self::assertNotContains($token, $rows[0]);
        self::assertContains(hash('sha256', $token), $rows[0]);
    }

    private static function tokenCount(): int
    {
        $connection = TestDatabase::connect();
        $count = $connection->fetchOne('SELECT COUNT(*) FROM kernel_tokens');
        $connection->close();

        return is_numeric($count) ? (int) $count : -1;
    }
}
