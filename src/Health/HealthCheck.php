<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Health;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DatabaseFailure;
use OxidNova\Kernel\Delivery\DeliveryGauge;
use OxidNova\Kernel\Event\Queue;
use OxidNova\Kernel\Migration\Migrator;
use Psr\Log\LoggerInterface;

/**
 * The runtime is healthy when its database answers and each migration is applied. A healthy runtime
 * reports the metrics of the event bus and of the delivery; the statements that read them are also the
 * check that the database answers.
 *
 * The migration state costs several queries. The image is immutable, so migrations that are complete stay
 * complete while the worker lives: the worker keeps that one fact. It is a fact of the installation, not
 * data of a request.
 */
final class HealthCheck
{
    private bool $migrationsAreComplete = false;

    public function __construct(
        private readonly Connection $connection,
        private readonly Migrator $migrator,
        private readonly Queue $queue,
        private readonly DeliveryGauge $delivery,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function report(): HealthReport
    {
        try {
            if (!$this->migrationsAreComplete()) {
                return HealthReport::unhealthy();
            }

            return HealthReport::healthy($this->queue->metrics(), $this->delivery->read());
        } catch (DatabaseFailure $failure) {
            // The text of a database failure can hold the DSN, so only the class is written.
            $this->logger->error('Health check: the database failed ({class}).', ['class' => $failure::class]);

            return HealthReport::unhealthy();
        }
    }

    private function migrationsAreComplete(): bool
    {
        if ($this->migrationsAreComplete) {
            return true;
        }
        $this->connection->executeQuery($this->connection->getDatabasePlatform()->getDummySelectSQL());

        return $this->migrationsAreComplete = $this->migrator->isComplete();
    }
}
