<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Database;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DatabaseFailure;
use Symfony\Component\HttpKernel\Event\ControllerEvent;

/**
 * A request that can change state runs in one database transaction: the state change, its events (the
 * outbox, architecture document section 17.2) and its audit entry (section 9.6.4 rule 8) are saved
 * together, or not at all. A request with a safe method has no transaction.
 */
final readonly class RequestTransaction
{
    public function __construct(private Connection $connection)
    {
    }

    /**
     * Begins the transaction: before the controller, after authentication.
     */
    public function __invoke(ControllerEvent $event): void
    {
        if ($event->isMainRequest() && !$event->getRequest()->isMethodSafe()) {
            $this->connection->beginTransaction();
        }
    }

    /**
     * Ends the transaction of the request, if it has one. The record of a successful request is part of
     * its transaction. A refused or failed request changes nothing, but its record is kept.
     *
     * @param Closure(): bool $record writes the record of the request, if it has one
     *
     * @throws DatabaseFailure when the record cannot be written; the changes of the request are then rolled back
     */
    public function end(bool $succeeded, Closure $record): void
    {
        if (!$this->connection->isTransactionActive()) {
            $record();

            return;
        }
        if (!$succeeded) {
            $this->connection->rollBack();
            $record();

            return;
        }
        try {
            $record();
            $this->connection->commit();
        } catch (DatabaseFailure $failure) {
            $this->connection->rollBack();
            throw $failure;
        }
    }
}
