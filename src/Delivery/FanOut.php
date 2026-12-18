<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Database\Engine;
use OxidNova\Kernel\Event\Bus;
use SensitiveParameter;

/**
 * One step of the worker on the bus: each event that it reads is queued for its subscribers.
 *
 * Each plugin gets its events in the order of the bus, one at a time. Two workers that read the bus at the
 * same time can commit their delivery rows in another order. So a database lock permits one reader: a
 * worker that does not get the lock reads nothing in this step. Each worker sends the queued events.
 * The lock belongs to the database session: it is free when the worker ends, also without a release.
 */
final readonly class FanOut
{
    private const string LOCK = 'oxid-nova-fan-out';

    public function __construct(
        private Bus $bus,
        private DeliveryQueue $queue,
        private Connection $connection,
        #[SensitiveParameter] private string $dsn,
    ) {
    }

    /**
     * @return int the number of events that the step read
     */
    public function run(): int
    {
        $engine = Engine::fromDsn($this->dsn);
        $held = $this->connection->fetchOne($engine->tryLockStatement(), [self::LOCK]);
        if (!is_numeric($held) || (int) $held !== 1) {
            return 0;
        }
        try {
            return $this->bus->consume($this->queue->add(...));
        } finally {
            $this->connection->fetchOne($engine->unlockStatement(), [self::LOCK]);
        }
    }
}
