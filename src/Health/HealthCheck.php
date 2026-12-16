<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Health;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DatabaseFailure;
use OxidNova\Kernel\Migration\Migrator;
use Psr\Log\LoggerInterface;

/**
 * The runtime is healthy when its database answers and each migration is applied.
 */
final readonly class HealthCheck
{
    public function __construct(
        private Connection $connection,
        private Migrator $migrator,
        private LoggerInterface $logger,
    ) {
    }

    public function status(): HealthStatus
    {
        try {
            $this->connection->executeQuery($this->connection->getDatabasePlatform()->getDummySelectSQL());

            return $this->migrator->isComplete() ? HealthStatus::Healthy : HealthStatus::Unhealthy;
        } catch (DatabaseFailure $failure) {
            // The text of a database failure can hold the DSN, so only the class is written.
            $this->logger->error('Health check: the database failed ({class}).', ['class' => $failure::class]);

            return HealthStatus::Unhealthy;
        }
    }
}
