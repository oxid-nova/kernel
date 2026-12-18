<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Plugin\Plugin;

/**
 * The event subscriptions of the registered plugins.
 */
final readonly class Subscriptions
{
    private const string TABLE = 'kernel_subscriptions';

    public function __construct(private Connection $connection)
    {
    }

    public function save(Plugin $plugin): void
    {
        foreach (Subscription::ofManifest($plugin->manifest) as $subscription) {
            $this->connection->insert(self::TABLE, [
                'plugin_id' => $plugin->id,
                'event' => $subscription->event,
                'version' => $subscription->version,
                'on_disabled' => $subscription->onDisabled,
            ]);
        }
    }

    public function removeOf(string $pluginId): void
    {
        $this->connection->delete(self::TABLE, ['plugin_id' => $pluginId]);
    }
}
