<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Support;

use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Database\ConnectionFactory;
use RuntimeException;

/**
 * The database of the integration tests. DATABASE_URL selects the engine, as in a deployment;
 * CI runs the tests one time for each supported engine.
 */
final class TestDatabase
{
    public static function url(): string
    {
        $url = getenv('DATABASE_URL');
        if (!is_string($url) || $url === '') {
            throw new RuntimeException('Set DATABASE_URL for the integration tests (see ./bin/dev-databases.sh in docs).');
        }

        return $url;
    }

    /**
     * @return string a DSN of the same engine for a server that does not answer
     */
    public static function unreachableUrl(): string
    {
        return (string) preg_replace('#@[^/]+/#', '@127.0.0.1:1/', self::url());
    }

    public static function connect(): Connection
    {
        return (new ConnectionFactory())->create(self::url());
    }

    /**
     * Removes each table, so that a test starts with an empty database.
     */
    public static function reset(): void
    {
        $connection = self::connect();
        foreach ($connection->createSchemaManager()->listTableNames() as $table) {
            $connection->executeStatement('DROP TABLE ' . $connection->quoteIdentifier($table));
        }
        $connection->close();
    }

    public static function hasTable(string $name): bool
    {
        $connection = self::connect();
        $exists = $connection->createSchemaManager()->tablesExist([$name]);
        $connection->close();

        return $exists;
    }
}
