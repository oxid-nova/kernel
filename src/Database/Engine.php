<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Database;

/**
 * The database engines of the platform. The DSN of the deployment selects one. This type and the
 * connection factory are the only places of the kernel that know the engines.
 */
enum Engine: string
{
    case MySql = 'mysql';
    case PostgreSql = 'postgresql';

    public static function fromDsn(string $dsn): self
    {
        $scheme = preg_match('#^([a-z0-9+.-]+)://#i', $dsn, $match) === 1 ? strtolower($match[1]) : '';

        return self::tryFrom($scheme) ?? throw UnsupportedDatabase::engine($scheme);
    }

    public function driver(): string
    {
        return match ($this) {
            self::MySql => 'pdo_mysql',
            self::PostgreSql => 'pdo_pgsql',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::MySql => 'MySQL',
            self::PostgreSql => 'PostgreSQL',
        };
    }

    public function minimumVersion(): string
    {
        return match ($this) {
            self::MySql => '8.4',
            self::PostgreSql => '16',
        };
    }

    /**
     * @return string a statement that waits for the lock with the name of its parameter, and then gives 1
     */
    public function lockStatement(): string
    {
        return match ($this) {
            self::MySql => 'SELECT GET_LOCK(?, -1)',
            self::PostgreSql => 'SELECT 1 FROM (SELECT pg_advisory_lock(hashtext(?))) AS held',
        };
    }

    /**
     * @return string a statement that gives 1 when it took the lock with the name of its parameter, and 0
     *                at once when another session holds it
     */
    public function tryLockStatement(): string
    {
        return match ($this) {
            self::MySql => 'SELECT COALESCE(GET_LOCK(?, 0), 0)',
            self::PostgreSql => 'SELECT CASE WHEN pg_try_advisory_lock(hashtext(?)) THEN 1 ELSE 0 END',
        };
    }

    /**
     * @return string a statement that releases the lock with the name of its parameter
     */
    public function unlockStatement(): string
    {
        return match ($this) {
            self::MySql => 'SELECT RELEASE_LOCK(?)',
            self::PostgreSql => 'SELECT pg_advisory_unlock(hashtext(?))',
        };
    }

    /**
     * The planner of each engine reads an index on ($isNull, $columns) in the order of the columns only for
     * its own form of the ORDER BY; with the other form it reads and sorts each row that the condition selects.
     *
     * @param string $columns one column, or several with ", " between them
     *
     * @return string the ORDER BY columns that give the rows where $isNull is NULL in the order of $columns
     */
    public function orderOfUnset(string $isNull, string $columns): string
    {
        return match ($this) {
            self::MySql => $columns,
            self::PostgreSql => $isNull . ', ' . $columns,
        };
    }

    /**
     * @return string a statement that gives the smallest value of the column in the rows where the other
     *                column is NULL, as "oldest", or no row
     */
    public function oldestStatement(string $table, string $column, string $isNull): string
    {
        $sql = 'SELECT %2$s AS oldest FROM %1$s WHERE %3$s IS NULL ORDER BY %4$s LIMIT 1';

        return sprintf($sql, $table, $column, $isNull, $this->orderOfUnset($isNull, $column));
    }

    /**
     * @param string $serverVersion the version text that the server reports
     */
    public function assertSupports(string $serverVersion): void
    {
        $number = preg_match('/^\d+(\.\d+)*/', $serverVersion, $match) === 1 ? $match[0] : '0';
        $isOtherProduct = $this === self::MySql && stripos($serverVersion, 'mariadb') !== false;
        if ($isOtherProduct || version_compare($number, $this->minimumVersion(), '<')) {
            throw UnsupportedDatabase::server($this, $serverVersion);
        }
    }
}
