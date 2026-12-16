<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Plugin;

use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Contract;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

/**
 * POST /v1/plugins: a merchant application registers a module. The platform does not load code; the plugin
 * is a row in the registry, in the state "installed".
 */
final class RegisterPluginTest extends TestCase
{
    public const array PLUGIN = [
        'name' => 'acme/erp-connector',
        'version' => '1.2.0',
        'base_url' => 'https://merchant.internal:8443',
        'manifest' => [
            'api' => 'v1',
            'scopes' => ['orders:read'],
            'events' => ['order.placed@1'],
            'hooks' => [['hook' => 'pricing.line_items.calculate@1', 'endpoint' => '/hooks/pricing']],
        ],
    ];

    public function testClientWithTheScopeRegistersAPlugin(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');

        $response = $api->send('POST', '/v1/plugins', $certificate, $api->token('erp', $certificate), self::PLUGIN);

        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame('', Contract::responseErrors('registerPlugin', $response));
        $plugin = Contract::body($response);
        self::assertSame('installed', $plugin['state']);
        self::assertSame(self::PLUGIN['name'], $plugin['name']);
        self::assertSame(self::PLUGIN['manifest'], $plugin['manifest']);
        self::assertNotSame('', $plugin['id']);
        self::assertSame(['erp'], array_column(self::plugins(), 'client_id'));
    }

    public function testManifestWithAHookThatTheContractDoesNotKnowIsRefusedWithTheField(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');
        $plugin = self::PLUGIN;
        $plugin['manifest']['hooks'] = [['hook' => 'orders.invented@1', 'endpoint' => '/hooks/x']];

        $response = $api->send('POST', '/v1/plugins', $certificate, $api->token('erp', $certificate), $plugin);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('', Contract::problemErrors($response));
        $fields = array_column((array) Contract::body($response)['errors'], 'field');
        self::assertContains('/manifest/hooks/0/hook', $fields);
        self::assertCount(0, self::plugins());
    }

    /**
     * The manifest schema demands "api". The refusal must name that reason: an empty JSON object is an
     * object, not a list.
     */
    public function testEmptyManifestObjectIsRefusedBecauseTheApiVersionIsMissing(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');
        $body = '{"name":"acme/empty","version":"1.0.0","base_url":"https://merchant.internal","manifest":{}}';

        $response = $api->send('POST', '/v1/plugins', $certificate, $api->token('erp', $certificate), $body);

        self::assertSame(422, $response->getStatusCode());
        $errors = (array) Contract::body($response)['errors'];
        self::assertSame(['/manifest'], array_column($errors, 'field'));
        self::assertStringContainsString('api', (string) json_encode(array_column($errors, 'message')));
    }

    public function testBaseUrlThatIsNotAUrlIsRefusedWithTheField(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');
        $plugin = ['base_url' => 'not a url'] + self::PLUGIN;

        $response = $api->send('POST', '/v1/plugins', $certificate, $api->token('erp', $certificate), $plugin);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['/base_url'], array_column((array) Contract::body($response)['errors'], 'field'));
    }

    public function testBodyThatIsNotJsonIsRefused(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');

        $response = $api->send('POST', '/v1/plugins', $certificate, $api->token('erp', $certificate), '{"name": ');

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('', Contract::problemErrors($response));
        self::assertCount(0, self::plugins());
    }

    public function testSecondPluginWithTheSameNameIsRefused(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');
        $token = $api->token('erp', $certificate);
        $api->send('POST', '/v1/plugins', $certificate, $token, self::PLUGIN);

        $response = $api->send('POST', '/v1/plugins', $certificate, $token, ['version' => '2.0.0'] + self::PLUGIN);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('', Contract::problemErrors($response));
        self::assertSame(['/name'], array_column((array) Contract::body($response)['errors'], 'field'));
        self::assertSame(['1.2.0'], array_column(self::plugins(), 'version'));
    }

    public function testSameIdempotencyKeyWithTheSameBodyReturnsTheFirstResult(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');
        $token = $api->token('erp', $certificate);
        $key = ['Idempotency-Key' => 'register-erp-0001'];

        $first = $api->send('POST', '/v1/plugins', $certificate, $token, self::PLUGIN, $key);
        $second = $api->send('POST', '/v1/plugins', $certificate, $token, self::PLUGIN, $key);

        self::assertSame(201, $first->getStatusCode(), (string) $first->getContent());
        self::assertSame(201, $second->getStatusCode());
        self::assertSame($first->getContent(), $second->getContent());
        self::assertCount(1, self::plugins());
    }

    public function testSameIdempotencyKeyWithADifferentBodyIsAnError(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');
        $token = $api->token('erp', $certificate);
        $key = ['Idempotency-Key' => 'register-erp-0001'];
        $api->send('POST', '/v1/plugins', $certificate, $token, self::PLUGIN, $key);

        $other = ['name' => 'acme/other'] + self::PLUGIN;
        $response = $api->send('POST', '/v1/plugins', $certificate, $token, $other, $key);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('', Contract::problemErrors($response));
        self::assertSame(['acme/erp-connector'], array_column(self::plugins(), 'name'));
    }

    public function testSameIdempotencyKeyOfADifferentClientIsADifferentRequest(): void
    {
        $api = Api::boot();
        $erp = $api->client('erp', 'plugins:write');
        $shop = $api->client('shop-app', 'plugins:write');
        $key = ['Idempotency-Key' => 'register-0001'];
        $api->send('POST', '/v1/plugins', $erp, $api->token('erp', $erp), self::PLUGIN, $key);

        $other = ['name' => 'acme/other'] + self::PLUGIN;
        $response = $api->send('POST', '/v1/plugins', $shop, $api->token('shop-app', $shop), $other, $key);

        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
    }

    public function testIdempotencyKeyThatIsTooShortIsRefused(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');
        $token = $api->token('erp', $certificate);

        $key = ['Idempotency-Key' => 'short'];

        $response = $api->send('POST', '/v1/plugins', $certificate, $token, self::PLUGIN, $key);

        self::assertSame(422, $response->getStatusCode());
        self::assertCount(0, self::plugins());
    }

    /**
     * @return list<array<string, string|int|null>>
     */
    private static function plugins(): array
    {
        return TestDatabase::rows('SELECT * FROM kernel_plugins');
    }
}
