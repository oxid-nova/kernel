<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Database\Row;
use OxidNova\Kernel\Database\UtcTime;

/**
 * Reads the delivery metrics. The events that are kept for a disabled plugin wait as intended: they are
 * not a lag.
 */
final readonly class DeliveryGauge
{
    private const string DEAD = 'SELECT COUNT(*) AS dead FROM kernel_deliveries WHERE state = ?';

    public function __construct(private Connection $connection, private NextEvents $next)
    {
    }

    public function read(): DeliveryMetrics
    {
        $now = UtcTime::now()->getTimestamp();
        $lag = 0;
        // The next event of a plugin is its oldest.
        foreach ($this->next->all() as $event) {
            $lag = max($lag, $now - $event->waitsSince->getTimestamp());
        }
        $dead = new Row($this->connection->fetchAssociative(self::DEAD, [DeliveryState::Dead->value]) ?: []);

        return new DeliveryMetrics($lag, $dead->integer('dead'));
    }
}
