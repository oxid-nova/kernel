<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Database;

use RuntimeException;

/**
 * The database of the deployment is not one that the platform supports. The runtime does not start.
 */
final class UnsupportedDatabase extends RuntimeException
{
    public static function engine(string $scheme): self
    {
        return new self(sprintf(
            'The database DSN names the engine "%s". The platform supports MySQL and PostgreSQL:'
            . ' use a DSN that starts with "mysql://" or "postgresql://".',
            $scheme,
        ));
    }

    public static function server(Engine $engine, string $serverVersion): self
    {
        return new self(sprintf(
            'The database server reports the version "%s". The platform needs %s %s or later.',
            $serverVersion,
            $engine->label(),
            $engine->minimumVersion(),
        ));
    }
}
