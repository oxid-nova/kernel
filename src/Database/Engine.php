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
