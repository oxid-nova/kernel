<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Database;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;

/**
 * Makes the database connection of the kernel from the DSN of the deployment. The connection opens at
 * its first use.
 */
final readonly class ConnectionFactory
{
    public function create(string $dsn): Connection
    {
        $engine = Engine::fromDsn($dsn);
        $parser = new DsnParser([$engine->value => $engine->driver()]);

        return DriverManager::getConnection($parser->parse($dsn));
    }
}
