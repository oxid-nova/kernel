<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

use OxidNova\Kernel\Database\OldRows;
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

    public function __construct(private OldRows $rows, private LoggerInterface $logger)
    {
    }

    /**
     * @return int the number of rows that this call removed; the caller runs it again while a batch is full
     */
    public function run(): int
    {
        $processed = UtcTime::before(self::RETENTION);
        $delivered = DeliveryState::Delivered->value;
        $removed = $this->rows->remove(MessengerTable::TABLE, ['id'], 'delivered_at < ?', [$processed])
            + $this->rows->remove(OutboxTable::TABLE, ['id'], 'sent_at < ?', [$processed])
            + $this->rows->remove(DeliveryQueue::TABLE, ['id'], 'state = ? AND finished_at < ?', [
                $delivered,
                $processed,
            ]);
        $waiting = [DeliveryState::Waiting->value, UtcTime::before(self::MAXIMUM_AGE)];
        $expired = $this->rows->remove(DeliveryQueue::TABLE, ['id'], 'state = ? AND created_at < ?', $waiting);
        if ($expired > 0) {
            $this->logger->warning(
                'Event delivery: {count} waiting events were older than the maximum age and are removed.',
                ['count' => $expired],
            );
        }

        return $removed + $expired;
    }
}
