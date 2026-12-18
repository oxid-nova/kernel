<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Event;

use Closure;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\ForUpdate\ConflictResolutionMode;
use Doctrine\DBAL\TransactionIsolationLevel;
use OxidNova\Kernel\Database\Engine;
use OxidNova\Kernel\Database\Row;
use OxidNova\Kernel\Database\UtcTime;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use UnexpectedValueException;

/**
 * The database transport as a worker reads it: the rows of the Messenger table that are not processed.
 * The worker of the kernel reads the table itself. A processed row gets its time in "delivered_at" and
 * stays for the retention time, so that the message rate of the health endpoint can count it.
 */
final readonly class MessengerBus implements Bus
{
    private const int BATCH = 100;

    public function __construct(
        private Connection $connection,
        #[SensitiveParameter] private string $dsn,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * The rows are locked, given to the handler and marked as processed in one transaction. A row that
     * another worker holds is left out. The transaction reads with the isolation level "read committed":
     * with the default level of MySQL the locking read also locks the gaps of the index, and a request that
     * saves a new event ends in a deadlock.
     */
    public function consume(Closure $handler): int
    {
        $this->connection->setTransactionIsolation(TransactionIsolationLevel::READ_COMMITTED);

        return $this->connection->transactional(function () use ($handler): int {
            $rows = $this->connection->createQueryBuilder()
                ->select('id', 'body')
                ->from(MessengerTable::TABLE)
                ->where('delivered_at IS NULL')
                ->orderBy(Engine::fromDsn($this->dsn)->orderOfUnset('delivered_at', 'available_at, id'))
                ->setMaxResults(self::BATCH)
                ->forUpdate(ConflictResolutionMode::SKIP_LOCKED)
                ->fetchAllAssociative();
            foreach ($rows as $row) {
                $this->handle(new Row($row), $handler);
            }
            if ($rows !== []) {
                $this->connection->executeStatement(
                    'UPDATE ' . MessengerTable::TABLE . ' SET delivered_at = ? WHERE id IN (?)',
                    [UtcTime::toDatabase(UtcTime::now()), array_column($rows, 'id')],
                    [1 => ArrayParameterType::INTEGER],
                );
            }

            return count($rows);
        });
    }

    /**
     * @param Closure(RecordedEvent): void $handler
     */
    private function handle(Row $row, Closure $handler): void
    {
        try {
            $event = RecordedEvent::fromJson($row->string('body'));
        } catch (UnexpectedValueException) {
            // The kernel writes only events. A row of another writer must not stop the events behind it.
            $context = ['id' => $row->integer('id')];
            $this->logger->error('Event bus: the row {id} of the Messenger table is no event.', $context);

            return;
        }
        $handler($event);
    }
}
