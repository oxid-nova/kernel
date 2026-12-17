<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Support;

use OxidNova\Kernel\Tests\Integration\Plugin\RegisterPluginTest;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The operator of an installation: a client that may read and change the plugin registry, with a token.
 */
final readonly class Operator
{
    public const string CLIENT = 'operator';

    private function __construct(private Api $api, private Certificate $certificate, private string $token)
    {
    }

    public static function of(Api $api): self
    {
        $certificate = $api->client(self::CLIENT, 'plugins:read', 'plugins:write');

        return new self($api, $certificate, $api->token(self::CLIENT, $certificate));
    }

    /**
     * The same operator at another platform node.
     */
    public function at(Api $node): self
    {
        return new self($node, $this->certificate, $this->token);
    }

    /**
     * @param array<string, mixed> $fields the fields that differ from the plugin of RegisterPluginTest
     *
     * @return string the ID of the new plugin
     */
    public function register(array $fields = []): string
    {
        $response = $this->tryToRegister($fields);
        $id = Contract::body($response)['id'] ?? null;

        return is_string($id) ? $id : throw new RuntimeException('Not registered: ' . $response->getContent());
    }

    /**
     * @param array<string, mixed> $fields the fields that differ from the plugin of RegisterPluginTest
     */
    public function tryToRegister(array $fields = []): Response
    {
        return $this->send('POST', '/v1/plugins', $fields + RegisterPluginTest::PLUGIN);
    }

    /**
     * @param list<array<string, string>> $hooks the hook registrations of the manifest
     *
     * @return string the ID of the new plugin, which is enabled
     */
    public function registerEnabled(string $name, array $hooks): string
    {
        $id = $this->register(['name' => $name, 'manifest' => ['api' => 'v1', 'hooks' => $hooks]]);
        $this->enable($id);

        return $id;
    }

    public function enable(string $pluginId): Response
    {
        return $this->send('POST', '/v1/plugins/' . $pluginId . '/enable');
    }

    public function disable(string $pluginId): Response
    {
        return $this->send('POST', '/v1/plugins/' . $pluginId . '/disable');
    }

    public function uninstall(string $pluginId): Response
    {
        return $this->send('DELETE', '/v1/plugins/' . $pluginId);
    }

    public function read(string $pluginId): Response
    {
        return $this->send('GET', '/v1/plugins/' . $pluginId);
    }

    /**
     * @param array<array-key, mixed>|null $body
     */
    private function send(string $method, string $path, ?array $body = null): Response
    {
        return $this->api->send($method, $path, $this->certificate, $this->token, $body);
    }
}
