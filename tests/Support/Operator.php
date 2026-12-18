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
     * @param array<string, mixed> $fields the fields that differ from the plugin of RegisterPluginTest; a
     *                                     field with the value null is left out
     */
    public function tryToRegister(array $fields = []): Response
    {
        $registration = array_filter(
            $fields + RegisterPluginTest::PLUGIN,
            static fn (mixed $value): bool => $value !== null,
        );

        return $this->send('POST', '/v1/plugins', $registration);
    }

    /**
     * Registers a plugin that subscribes to the state changes of plugins. The test needs
     * PLATFORM_DEV_API_WITHOUT_MTLS=1: the receiver of a test has no certificate.
     *
     * @param string $path the path of the receiver; it decides how the receiver answers
     * @param string $onDisabled what the platform does with the events while the plugin is disabled
     *
     * @return string the ID of the new plugin, which is installed
     */
    public function subscriber(
        string $name,
        Receiver $receiver,
        string $path = '/events',
        string $onDisabled = 'keep',
    ): string {
        return $this->register([
            'name' => $name,
            'base_url' => $receiver->url,
            'events_endpoint' => $path,
            'manifest' => [
                'api' => 'v1',
                'events' => [['event' => 'plugin.state_changed@1', 'on_disabled' => $onDisabled]],
            ],
        ]);
    }

    /**
     * Registers a plugin without events. The registration is one event for the subscribers.
     *
     * @return string the ID of the new plugin
     */
    public function plain(string $name): string
    {
        return $this->register(['name' => $name, 'events_endpoint' => null, 'manifest' => ['api' => 'v1']]);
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

    /**
     * @param string|null $key the idempotency key of the call
     */
    public function enable(string $pluginId, ?string $key = null): Response
    {
        return $this->send('POST', '/v1/plugins/' . $pluginId . '/enable', null, $key);
    }

    /**
     * @param string|null $key the idempotency key of the call
     */
    public function disable(string $pluginId, ?string $key = null): Response
    {
        return $this->send('POST', '/v1/plugins/' . $pluginId . '/disable', null, $key);
    }

    /**
     * @param string|null $key the idempotency key of the call
     */
    public function uninstall(string $pluginId, ?string $key = null): Response
    {
        return $this->send('DELETE', '/v1/plugins/' . $pluginId, null, $key);
    }

    public function read(string $pluginId): Response
    {
        return $this->send('GET', '/v1/plugins/' . $pluginId);
    }

    /**
     * @param array<array-key, mixed>|null $body
     */
    private function send(string $method, string $path, ?array $body = null, ?string $key = null): Response
    {
        $headers = $key === null ? [] : ['Idempotency-Key' => $key];

        return $this->api->send($method, $path, $this->certificate, $this->token, $body, $headers);
    }
}
