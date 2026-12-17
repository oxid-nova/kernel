<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Event;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\TransactionIsolationLevel;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;

/**
 * Publishes the unsent rows of the outbox table to the broker (architecture document, section 17.2, steps
 * 2 to 5). A row is marked as sent in the transaction that locked it, after the broker confirmed each
 * message. A failure rolls the transaction back: the rows stay unsent, and an event can arrive two times.
 *
 * The transaction reads with the isolation level "read committed". With the default level of MySQL the
 * locking read also locks the gaps of the index, and a request that saves a new event ends in a deadlock.
 */
final readonly class OutboxRelay
{
    private const int BATCH = 100;

    public function __construct(
        private Connection $connection,
        private OutboxTable $outbox,
        private SenderInterface $broker,
    ) {
    }

    /**
     * @return int the number of events that this call sent; 0 when no unsent row is free
     */
    public function relayBatch(): int
    {
        $this->connection->setTransactionIsolation(TransactionIsolationLevel::READ_COMMITTED);

        return $this->connection->transactional(function (): int {
            $events = $this->outbox->lockUnsent(self::BATCH);
            if ($events === []) {
                return 0;
            }
            foreach ($events as $event) {
                $this->broker->send(new Envelope($event));
            }
            $this->outbox->markSent(array_keys($events));

            return count($events);
        });
    }

    /**
     * After a failure the next batch uses a new database connection.
     */
    public function reset(): void
    {
        $this->connection->close();
    }
}
