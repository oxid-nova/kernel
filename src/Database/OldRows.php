<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Database;

use Doctrine\DBAL\Connection;

/**
 * Removes rows that are needed no more, one batch for each call, so that no statement holds many locks.
 * The caller runs it again while a batch is full.
 */
final readonly class OldRows
{
    public const int BATCH = 1000;

    public function __construct(private Connection $connection)
    {
    }

    /**
     * @param list<string> $key the columns of the primary key
     * @param string $condition a condition that an index answers
     * @param list<string> $parameters
     * @return int the number of rows that this call removed
     */
    public function remove(string $table, array $key, string $condition, array $parameters): int
    {
        $columns = implode(', ', $key);
        $select = sprintf('SELECT %s FROM %s WHERE %s', $columns, $table, $condition);
        $sql = $this->connection->getDatabasePlatform()->modifyLimitQuery($select, self::BATCH);
        $rows = $this->connection->fetchAllNumeric($sql, $parameters);
        if ($rows === []) {
            return 0;
        }
        $one = '(' . implode(', ', array_fill(0, count($key), '?')) . ')';
        $all = implode(', ', array_fill(0, count($rows), $one));

        return (int) $this->connection->executeStatement(
            sprintf('DELETE FROM %s WHERE (%s) IN (%s)', $table, $columns, $all),
            array_merge(...$rows),
        );
    }
}
