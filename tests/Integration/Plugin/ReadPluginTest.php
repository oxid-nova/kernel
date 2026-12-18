<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Plugin;

use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Contract;
use PHPUnit\Framework\TestCase;

/**
 * GET /v1/plugins and GET /v1/plugins/{pluginId}.
 */
final class ReadPluginTest extends TestCase
{
    public function testEmptyRegistryIsAnEmptyList(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:read');

        $response = $api->send('GET', '/v1/plugins', $certificate, $api->token('erp', $certificate));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"data":[]}', $response->getContent());
    }

    public function testListHoldsEachRegisteredPlugin(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:read', 'plugins:write');
        $token = $api->token('erp', $certificate);
        $api->send('POST', '/v1/plugins', $certificate, $token, RegisterPluginTest::PLUGIN);
        $api->send('POST', '/v1/plugins', $certificate, $token, ['name' => 'acme/tax'] + RegisterPluginTest::PLUGIN);

        $response = $api->send('GET', '/v1/plugins', $certificate, $token);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('', Contract::responseErrors('listPlugins', $response));
        $names = array_column((array) Contract::body($response)['data'], 'name');
        self::assertSame(['acme/erp-connector', 'acme/tax'], $names);
    }

    public function testOnePluginIsReadByItsId(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:read', 'plugins:write');
        $token = $api->token('erp', $certificate);
        $created = $api->send('POST', '/v1/plugins', $certificate, $token, RegisterPluginTest::PLUGIN);
        $id = Contract::body($created)['id'];
        self::assertIsString($id);

        $response = $api->send('GET', '/v1/plugins/' . $id, $certificate, $token);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('', Contract::responseErrors('getPlugin', $response));
        self::assertSame(Contract::body($created) + ['queued_events' => 0], Contract::body($response));
    }

    public function testUnknownIdIsNotFound(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:read');

        $response = $api->send('GET', '/v1/plugins/no-such-plugin', $certificate, $api->token('erp', $certificate));

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('', Contract::problemErrors($response));
    }
}
