<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Event;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\ForUpdate\ConflictResolutionMode;
use OxidNova\Kernel\Database\Engine;
use OxidNova\Kernel\Database\Row;
use OxidNova\Kernel\Database\UtcTime;

/**
 * The outbox table of the RabbitMQ transport (architecture document, section 17.2). The state change
 * saves the event here; the relay worker publishes it to the broker and marks the row as sent.
 */
final readonly class OutboxTable implements Queue
{
    public const string TABLE = 'kernel_outbox';

    public function __construct(private Connection $connection, private QueueGauge $gauge, private string $dsn)
    {
    }

    public function add(RecordedEvent $event): void
    {
        $this->connection->insert(self::TABLE, [
            'body' => $event->toJson(),
            'created_at' => UtcTime::toDatabase(UtcTime::now()),
        ]);
    }

    public function metrics(): QueueMetrics
    {
        return $this->gauge->read(Transport::Amqp, self::TABLE, 'created_at', 'sent_at');
    }

    /**
     * Locks the oldest unsent rows for the transaction of the caller. A row that another relay worker
     * holds is left out, so that several workers do not wait for each other.
     *
     * @return array<int, RecordedEvent> row ID => event, oldest first
     */
    public function lockUnsent(int $limit): array
    {
        $query = $this->connection->createQueryBuilder()
            ->select('id', 'body')
            ->from(self::TABLE)
            ->where('sent_at IS NULL')
            ->orderBy(Engine::fromDsn($this->dsn)->orderOfUnset('sent_at', 'created_at, id'))
            ->setMaxResults($limit)
            ->forUpdate(ConflictResolutionMode::SKIP_LOCKED);
        $events = [];
        foreach ($query->fetchAllAssociative() as $values) {
            $row = new Row($values);
            $events[$row->integer('id')] = RecordedEvent::fromJson($row->string('body'));
        }

        return $events;
    }

    /**
     * @param list<int> $ids
     */
    public function markSent(array $ids): void
    {
        $this->connection->executeStatement(
            'UPDATE ' . self::TABLE . ' SET sent_at = ? WHERE id IN (?)',
            [UtcTime::toDatabase(UtcTime::now()), $ids],
            [1 => ArrayParameterType::INTEGER],
        );
    }
}
