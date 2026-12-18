<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Database\UtcTime;
use OxidNova\Kernel\Event\MessengerTable;
use OxidNova\Kernel\Event\OutboxTable;
use Psr\Log\LoggerInterface;

/**
 * Removes the rows that the event bus and the delivery need no more (architecture document, section 17.1,
 * database transport rule 3), in batches, so that no statement holds many locks.
 */
final readonly class Cleanup
{
    /** Seconds that a processed row stays: 24 hours (owner decision 2026-12-18, provisional). */
    private const int RETENTION = 86_400;

    /** Seconds after which a waiting event is removed: 7 days (section 9.6.4 rule 4; provisional). */
    private const int MAXIMUM_AGE = 604_800;

    private const int BATCH = 1000;

    public function __construct(private Connection $connection, private LoggerInterface $logger)
    {
    }

    /**
     * @return int the number of rows that this call removed; the caller runs it again while a batch is full
     */
    public function run(): int
    {
        $processed = self::before(self::RETENTION);
        $delivered = DeliveryState::Delivered->value;
        $removed = $this->remove(MessengerTable::TABLE, 'delivered_at < ?', [$processed])
            + $this->remove(OutboxTable::TABLE, 'sent_at < ?', [$processed])
            + $this->remove(DeliveryQueue::TABLE, 'state = ? AND finished_at < ?', [$delivered, $processed]);
        $waiting = [DeliveryState::Waiting->value, self::before(self::MAXIMUM_AGE)];
        $expired = $this->remove(DeliveryQueue::TABLE, 'state = ? AND created_at < ?', $waiting);
        if ($expired > 0) {
            $this->logger->warning(
                'Event delivery: {count} waiting events were older than the maximum age and are removed.',
                ['count' => $expired],
            );
        }

        return $removed + $expired;
    }

    /**
     * @param list<string> $parameters
     */
    private function remove(string $table, string $condition, array $parameters): int
    {
        $select = sprintf('SELECT id FROM %s WHERE %s', $table, $condition);
        $sql = $this->connection->getDatabasePlatform()->modifyLimitQuery($select, self::BATCH);
        $ids = $this->connection->fetchFirstColumn($sql, $parameters);
        if ($ids === []) {
            return 0;
        }

        return (int) $this->connection->executeStatement(
            sprintf('DELETE FROM %s WHERE id IN (?)', $table),
            [$ids],
            [ArrayParameterType::INTEGER],
        );
    }

    private static function before(int $seconds): string
    {
        return UtcTime::toDatabase(UtcTime::now()->modify('-' . $seconds . ' seconds'));
    }
}
