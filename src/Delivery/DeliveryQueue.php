<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Database\Row;
use OxidNova\Kernel\Database\UtcTime;
use OxidNova\Kernel\Event\RecordedEvent;
use OxidNova\Kernel\Plugin\PluginState;

/**
 * The delivery queue of the plugins, as the event bus and the plugin lifecycle change it (architecture
 * document, section 9.6.2, column "Events").
 */
final readonly class DeliveryQueue
{
    public const string TABLE = 'kernel_deliveries';

    /**
     * An enabled plugin gets the event. A disabled plugin gets it later, when its subscription says
     * "keep". A plugin that is only installed gets nothing.
     */
    private const string ADD = <<<'SQL'
        INSERT INTO kernel_deliveries (plugin_id, event_id, body, on_disabled, state, created_at, available_at)
        SELECT s.plugin_id, ?, ?, s.on_disabled, ?, ?, ?
        FROM kernel_subscriptions s
        JOIN kernel_plugins p ON p.id = s.plugin_id
        WHERE s.event = ? AND s.version = ? AND (p.state = ? OR (p.state = ? AND s.on_disabled = ?))
        SQL;

    public function __construct(private Connection $connection)
    {
    }

    /**
     * One row for each plugin that gets the event, with one statement.
     */
    public function add(RecordedEvent $event): void
    {
        $now = UtcTime::toDatabase(UtcTime::now());
        $this->connection->executeStatement(self::ADD, [
            $event->id,
            $event->toJson(),
            DeliveryState::Waiting->value,
            $now,
            $now,
            $event->type,
            $event->version,
            PluginState::Enabled->value,
            PluginState::Disabled->value,
            Subscription::KEEP,
        ]);
    }

    /**
     * Removes the waiting events of the subscriptions that say "discard". The lifecycle calls it when the
     * plugin is disabled, and again when it is enabled: an event that the worker queued at the moment of
     * the disable must not arrive after the plugin is enabled again.
     */
    public function discardOf(string $pluginId): void
    {
        $this->connection->delete(self::TABLE, [
            'plugin_id' => $pluginId,
            'state' => DeliveryState::Waiting->value,
            'on_disabled' => Subscription::DISCARD,
        ]);
    }

    /**
     * Deletes the queue of a plugin that is uninstalled.
     */
    public function removeOf(string $pluginId): void
    {
        $this->connection->delete(self::TABLE, ['plugin_id' => $pluginId]);
    }

    /**
     * @return int the number of events that wait for the plugin (architecture document, section 9.6.4 rule 5)
     */
    public function waitingOf(string $pluginId): int
    {
        $sql = 'SELECT COUNT(*) AS waiting FROM ' . self::TABLE . ' WHERE plugin_id = ? AND state = ?';
        $row = $this->connection->fetchAssociative($sql, [$pluginId, DeliveryState::Waiting->value]);

        return (new Row($row ?: []))->integer('waiting');
    }
}
