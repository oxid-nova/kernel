<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Auth;

use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Contract;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use OxidNova\PlatformContracts\Api\MerchantApi;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * The "security" block of each operation in the OpenAPI file decides what a caller must show. The kernel
 * has no second list.
 */
final class ScopeEnforcementTest extends TestCase
{
    public function testCallWithoutATokenIsNotAuthenticated(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:read');

        $response = $api->send('GET', '/v1/plugins', $certificate);

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('Bearer', $response->headers->get('WWW-Authenticate'));
        self::assertSame('', Contract::problemErrors($response));
    }

    public function testTokenWithoutTheScopeOfTheOperationIsForbidden(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');

        $response = $api->send('GET', '/v1/plugins', $certificate, $api->token('erp', $certificate));

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('', Contract::problemErrors($response));
    }

    public function testTokenWithTheScopeIsAccepted(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:read');

        $response = $api->send('GET', '/v1/plugins', $certificate, $api->token('erp', $certificate));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
    }

    public function testExpiredTokenIsNotAuthenticated(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:read');
        $token = $api->token('erp', $certificate);
        $connection = TestDatabase::connect();
        $connection->executeStatement("UPDATE kernel_tokens SET expires_at = '2020-01-01 00:00:00'");
        $connection->close();

        self::assertSame(401, $api->send('GET', '/v1/plugins', $certificate, $token)->getStatusCode());
    }

    public function testTokenThatWasNotIssuedIsNotAuthenticated(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:read');

        self::assertSame(401, $api->send('GET', '/v1/plugins', $certificate, 'not-a-token')->getStatusCode());
    }

    public function testTokenOfADifferentCertificateIsNotAuthenticated(): void
    {
        $api = Api::boot();
        $token = $api->token('erp', $api->client('erp', 'plugins:read'));
        $other = $api->client('shop-app', 'plugins:read');

        self::assertSame(401, $api->send('GET', '/v1/plugins', $other, $token)->getStatusCode());
    }

    public function testTokenWithoutACertificateIsNotAuthenticated(): void
    {
        $api = Api::boot();
        $token = $api->token('erp', $api->client('erp', 'plugins:read'));

        self::assertSame(401, $api->send('GET', '/v1/plugins', null, $token)->getStatusCode());
    }

    public function testOperationThatIsNotImplementedIsProtectedInTheSameWay(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:read');
        $reader = $api->client('catalog-reader', 'catalog:read');

        $withoutScope = $api->send('GET', '/v1/products', $certificate, $api->token('erp', $certificate));
        $withScope = $api->send('GET', '/v1/products', $reader, $api->token('catalog-reader', $reader));

        self::assertSame(401, $api->send('GET', '/v1/products', $certificate)->getStatusCode());
        self::assertSame(403, $withoutScope->getStatusCode());
        self::assertSame(501, $withScope->getStatusCode());
        self::assertSame('', Contract::problemErrors($withScope));
    }

    public function testRoutesOfTheKernelAreTheOperationsOfTheContract(): void
    {
        $router = Api::boot()->kernel->getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        $routes = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            $routes[$name] = implode(',', $route->getMethods()) . ' ' . $route->getPath();
        }
        $operations = [];
        foreach (MerchantApi::version1()->operations() as $operation) {
            $operations[$operation->id] = $operation->method . ' /v1' . $operation->path;
        }
        ksort($routes);
        ksort($operations);

        self::assertSame($operations, $routes);
    }
}
