<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Plugin;

use OxidNova\Kernel\Auth\ClientNotCreated;
use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Operator;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

/**
 * The credentials of a merchant module follow the state of its plugin (section 9.6.2): issued but not
 * active when installed, active when enabled, suspended when disabled, revoked at uninstall.
 */
final class CredentialStateTest extends TestCase
{
    private const string PLUGIN = 'acme/erp-connector';

    public function testClientOfAPluginThatIsNotRegisteredGetsNoToken(): void
    {
        $api = Api::boot();
        $certificate = $api->pluginClient('erp', self::PLUGIN, 'plugins:read');

        self::assertSame(401, $api->requestToken('erp', $certificate)->getStatusCode());
    }

    public function testClientOfAnInstalledPluginGetsNoToken(): void
    {
        $api = Api::boot();
        Operator::of($api)->register();
        $certificate = $api->pluginClient('erp', self::PLUGIN, 'plugins:read');

        self::assertSame(401, $api->requestToken('erp', $certificate)->getStatusCode());
    }

    public function testClientOfAnEnabledPluginCallsTheApi(): void
    {
        $api = Api::boot();
        $operator = Operator::of($api);
        $operator->enable($operator->register());
        $certificate = $api->pluginClient('erp', self::PLUGIN, 'plugins:read');

        $response = $api->send('GET', '/v1/plugins', $certificate, $api->token('erp', $certificate));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
    }

    public function testTokenOfADisabledPluginIsRefusedOnItsNextCallAndAcceptedAfterEnable(): void
    {
        $api = Api::boot();
        $operator = Operator::of($api);
        $id = $operator->register();
        $operator->enable($id);
        $certificate = $api->pluginClient('erp', self::PLUGIN, 'plugins:read');
        $token = $api->token('erp', $certificate);

        $operator->disable($id);
        $whileDisabled = $api->send('GET', '/v1/plugins', $certificate, $token);
        $newToken = $api->requestToken('erp', $certificate);
        $operator->enable($id);
        $afterEnable = $api->send('GET', '/v1/plugins', $certificate, $token);

        self::assertSame(401, $whileDisabled->getStatusCode());
        self::assertSame(401, $newToken->getStatusCode());
        self::assertSame(200, $afterEnable->getStatusCode());
    }

    public function testUninstallRemovesTheClientAndItsTokens(): void
    {
        $api = Api::boot();
        $operator = Operator::of($api);
        $id = $operator->register();
        $operator->enable($id);
        $certificate = $api->pluginClient('erp', self::PLUGIN, 'plugins:read');
        $token = $api->token('erp', $certificate);

        $operator->uninstall($id);

        self::assertSame(401, $api->send('GET', '/v1/plugins', $certificate, $token)->getStatusCode());
        self::assertSame(401, $api->requestToken('erp', $certificate)->getStatusCode());
        self::assertSame([['id' => Operator::CLIENT]], TestDatabase::rows('SELECT id FROM kernel_clients'));
        self::assertSame(
            [['client_id' => Operator::CLIENT]],
            TestDatabase::rows('SELECT DISTINCT client_id FROM kernel_tokens'),
        );
    }

    public function testPluginWithTheSameNameThatIsRegisteredAgainDoesNotGiveTheOldClientBack(): void
    {
        $api = Api::boot();
        $operator = Operator::of($api);
        $id = $operator->register();
        $operator->enable($id);
        $certificate = $api->pluginClient('erp', self::PLUGIN, 'plugins:read');
        $token = $api->token('erp', $certificate);
        $operator->uninstall($id);

        $operator->enable($operator->register());

        self::assertSame(401, $api->send('GET', '/v1/plugins', $certificate, $token)->getStatusCode());
    }

    public function testClientWithoutAPluginIsNotAffectedByAPluginState(): void
    {
        $api = Api::boot();
        $operator = Operator::of($api);
        $id = $operator->register();

        $operator->enable($id);
        $operator->disable($id);

        self::assertSame(200, $operator->read($id)->getStatusCode());
    }

    public function testClientOfAPluginCannotHoldTheScopeToWriteTheRegistry(): void
    {
        $api = Api::boot();

        $this->expectException(ClientNotCreated::class);

        $api->pluginClient('erp', self::PLUGIN, 'plugins:read', 'plugins:write');
    }

    public function testPluginNameOfAClientMustNotBeEmpty(): void
    {
        $api = Api::boot();

        $this->expectException(ClientNotCreated::class);

        $api->pluginClient('erp', '', 'plugins:read');
    }
}
