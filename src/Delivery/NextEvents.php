<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Database\Row;
use OxidNova\Kernel\Database\UtcTime;
use OxidNova\Kernel\Plugin\PluginState;

/**
 * Reads the next event of each enabled plugin that receives events (owner decision 2026-12-18: the events
 * of one plugin are sent one at a time, in the order of the bus).
 *
 * The statement names each plugin as a value. With that form each engine reads one index entry for each
 * plugin. With a join or a sub-select for each plugin row, MySQL reads each waiting row of the table when
 * one plugin has many kept events (found by DeliveryMetricsTest).
 */
final readonly class NextEvents
{
    private const string RECEIVERS = <<<'SQL'
        SELECT id, base_url, events_endpoint, signing_key FROM kernel_plugins
        WHERE state = ? AND events_endpoint IS NOT NULL AND signing_key IS NOT NULL
        SQL;

    private const string NEXT = '(SELECT id, plugin_id, created_at FROM kernel_deliveries'
        . ' WHERE plugin_id = ? AND state = ? ORDER BY id LIMIT 1)';

    /** Plugins in one statement. */
    private const int CHUNK = 100;

    public function __construct(private Connection $connection)
    {
    }

    /**
     * @return list<NextEvent> not more than one for each plugin
     */
    public function all(): array
    {
        $receivers = [];
        foreach ($this->connection->fetchAllAssociative(self::RECEIVERS, [PluginState::Enabled->value]) as $values) {
            $receivers[(new Row($values))->string('id')] = new Row($values);
        }
        $events = [];
        foreach (array_chunk(array_keys($receivers), self::CHUNK) as $plugins) {
            foreach ($this->nextOf(array_map(strval(...), $plugins)) as $next) {
                $receiver = $receivers[$next->string('plugin_id')];
                $events[] = new NextEvent(
                    $next->integer('id'),
                    UtcTime::fromDatabase($next->string('created_at')),
                    rtrim($receiver->string('base_url'), '/') . $receiver->string('events_endpoint'),
                    $receiver->string('signing_key'),
                );
            }
        }

        return $events;
    }

    /**
     * @param list<string> $plugins
     *
     * @return list<Row>
     */
    private function nextOf(array $plugins): array
    {
        $sql = implode(' UNION ALL ', array_fill(0, count($plugins), self::NEXT));
        $parameters = [];
        foreach ($plugins as $plugin) {
            array_push($parameters, $plugin, DeliveryState::Waiting->value);
        }

        return array_map(
            static fn (array $values): Row => new Row($values),
            $this->connection->fetchAllAssociative($sql, $parameters),
        );
    }
}
