<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Health;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DatabaseFailure;
use OxidNova\Kernel\Migration\Migrator;
use Psr\Log\LoggerInterface;

/**
 * The runtime is healthy when its database answers and each migration is applied.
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
        private readonly LoggerInterface $logger,
    ) {
    }

    public function status(): HealthStatus
    {
        try {
            $this->connection->executeQuery($this->connection->getDatabasePlatform()->getDummySelectSQL());

            $this->migrationsAreComplete = $this->migrationsAreComplete || $this->migrator->isComplete();

            return $this->migrationsAreComplete ? HealthStatus::Healthy : HealthStatus::Unhealthy;
        } catch (DatabaseFailure $failure) {
            // The text of a database failure can hold the DSN, so only the class is written.
            $this->logger->error('Health check: the database failed ({class}).', ['class' => $failure::class]);

            return HealthStatus::Unhealthy;
        }
    }
}
