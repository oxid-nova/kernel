<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Database;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DatabaseFailure;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Worker mode, rule 3: a worker lives longer than a database connection. Before each request this
 * listener checks the connection, and drops one that the database closed. The next statement then opens
 * a new connection.
 */
final readonly class ConnectionKeeper
{
    public function __construct(private Connection $connection)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || !$this->connection->isConnected()) {
            return;
        }
        try {
            $this->connection->executeQuery($this->connection->getDatabasePlatform()->getDummySelectSQL());
        } catch (DatabaseFailure) {
            $this->connection->close();
        }
    }
}
