<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Database\Row;
use OxidNova\Kernel\Database\UtcTime;

/**
 * The dead events: not accepted after the last retry (architecture document, section 17.3 rule 5). The
 * operator reads them and decides to send one again.
 */
final readonly class DeadLetters
{
    private const string ALL = <<<'SQL'
        SELECT d.id, d.event_id, d.attempts, d.finished_at, p.name
        FROM kernel_deliveries d LEFT JOIN kernel_plugins p ON p.id = d.plugin_id
        WHERE d.state = ? ORDER BY d.id
        SQL;

    public function __construct(private Connection $connection)
    {
    }

    /**
     * @return list<array{string, string, string, string, string}> delivery ID, plugin name, event ID, attempts,
     *                                                               time of the last attempt (UTC)
     */
    public function all(): array
    {
        $letters = [];
        foreach ($this->connection->fetchAllAssociative(self::ALL, [DeliveryState::Dead->value]) as $values) {
            $row = new Row($values);
            $letters[] = [
                $row->string('id'),
                $row->stringOrNull('name') ?? '(uninstalled)',
                $row->string('event_id'),
                $row->string('attempts'),
                $row->string('finished_at'),
            ];
        }

        return $letters;
    }

    /**
     * The event waits again, as the next event of its plugin, with all retries. The maximum age of a
     * waiting event counts from this moment.
     *
     * @return bool false when no dead event has the ID
     */
    public function sendAgain(int $deliveryId): bool
    {
        $rows = $this->connection->update(
            DeliveryQueue::TABLE,
            [
                'state' => DeliveryState::Waiting->value,
                'attempts' => 0,
                'created_at' => UtcTime::toDatabase(UtcTime::now()),
                'available_at' => UtcTime::toDatabase(UtcTime::now()),
                'finished_at' => null,
            ],
            ['id' => $deliveryId, 'state' => DeliveryState::Dead->value],
        );

        return $rows === 1;
    }
}
