<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Database;

use Doctrine\DBAL\Connection;

/**
 * Checks at container start that the database server is one that the platform supports.
 */
final readonly class ServerCheck
{
    public function __construct(private Connection $connection, private string $dsn)
    {
    }

    /**
     * @throws UnsupportedDatabase
     */
    public function assertSupported(): void
    {
        Engine::fromDsn($this->dsn)->assertSupports($this->connection->getServerVersion());
    }
}
