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
    /** The value of DATABASE_URL at the first call. A test can change the variable for the kernel after that. */
    private static ?string $url = null;

    public static function url(): string
    {
        if (self::$url !== null) {
            return self::$url;
        }
        $url = getenv('DATABASE_URL');
        if (!is_string($url) || $url === '') {
            throw new RuntimeException('Set DATABASE_URL for the integration tests (./bin/dev-databases.sh in docs).');
        }

        return self::$url = $url;
    }

    /**
     * Sets the DSN that the next kernel reads, as the deployment does with the variable DATABASE_URL.
     */
    public static function giveToKernel(string $url): void
    {
        $_SERVER['DATABASE_URL'] = $_ENV['DATABASE_URL'] = $url;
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
        $manager = $connection->createSchemaManager();
        // Foreign keys first, then the tables.
        $manager->dropSchemaObjects($manager->introspectSchema());
        $connection->close();
    }

    /**
     * A change that a test makes to the database, for example to break a table.
     */
    public static function execute(string $sql): void
    {
        $connection = self::connect();
        $connection->executeStatement($sql);
        $connection->close();
    }

    public static function hasTable(string $name): bool
    {
        $connection = self::connect();
        $exists = $connection->createSchemaManager()->tablesExist([$name]);
        $connection->close();

        return $exists;
    }

    /**
     * @return list<array<string, string|int|null>> the rows of a query, for the assertions of a test
     */
    public static function rows(string $sql): array
    {
        $connection = self::connect();
        $rows = [];
        foreach ($connection->fetchAllAssociative($sql) as $row) {
            $rows[] = array_map(static fn (mixed $value): string|int|null => match (true) {
                is_int($value), is_string($value), $value === null => $value,
                default => throw new RuntimeException('A column holds a value that is not text or a number.'),
            }, $row);
        }
        $connection->close();

        return $rows;
    }
}
