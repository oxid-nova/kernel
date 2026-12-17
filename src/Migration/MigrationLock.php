<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Migration;

use Closure;
use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Database\Engine;
use RuntimeException;

/**
 * Several nodes can start at the same time on one database. The node that holds this lock applies the
 * migrations; each other node waits and then finds them applied. The lock belongs to the database
 * session, so the database releases it when a node stops in the middle.
 */
final readonly class MigrationLock
{
    private const string NAME = 'oxid-nova:migrate';

    public function __construct(private Connection $connection, private string $dsn)
    {
    }

    /**
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    public function hold(Closure $work): mixed
    {
        $engine = Engine::fromDsn($this->dsn);
        $held = $this->connection->fetchOne($engine->lockStatement(), [self::NAME]);
        if (!is_numeric($held) || (int) $held !== 1) {
            throw new RuntimeException('The database did not give the migration lock.');
        }
        try {
            return $work();
        } finally {
            $this->connection->fetchOne($engine->unlockStatement(), [self::NAME]);
        }
    }
}
