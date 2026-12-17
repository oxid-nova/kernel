<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Event;

use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Database\Engine;
use OxidNova\Kernel\Database\Row;
use OxidNova\Kernel\Database\UtcTime;

/**
 * Reads the queue metrics of a table that holds events, with one statement. Each of its two parts reads
 * an index, also when many events wait.
 */
final readonly class QueueGauge
{
    private const int RATE_WINDOW = 60;

    public function __construct(private Connection $connection, private string $dsn)
    {
    }

    /**
     * @param string $waitsSince the column with the time from which the event waits
     * @param string $leftAt the column that is NULL while the event did not leave the table
     */
    public function read(Transport $transport, string $table, string $waitsSince, string $leftAt): QueueMetrics
    {
        $now = UtcTime::now();
        $sql = sprintf(
            'SELECT (%s) AS oldest, (SELECT COUNT(*) FROM %s WHERE created_at > ?) AS recent',
            Engine::fromDsn($this->dsn)->oldestStatement($table, $waitsSince, $leftAt),
            $table,
        );
        $windowStart = UtcTime::toDatabase($now->modify('-' . self::RATE_WINDOW . ' seconds'));
        $row = new Row($this->connection->fetchAssociative($sql, [$windowStart]) ?: []);
        $oldest = $row->stringOrNull('oldest');
        $lag = $oldest === null ? 0 : $now->getTimestamp() - UtcTime::fromDatabase($oldest)->getTimestamp();

        return new QueueMetrics($transport, max(0, $lag), $row->integer('recent'));
    }
}
