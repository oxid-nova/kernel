<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;
use OxidNova\KernelContracts\Migration;

/**
 * Applies the database migrations of the runtime at container start, and tells if the schema is complete.
 */
final readonly class Migrator
{
    private const string VERSION_TABLE = 'kernel_migration_versions';

    /**
     * @param array<string, string> $migrationPaths PHP namespace of the migration classes => directory
     */
    public function __construct(
        private Connection $connection,
        private array $migrationPaths,
    ) {
    }

    /**
     * @return int the number of migrations that this call applied
     */
    public function migrate(): int
    {
        if ($this->migrationPaths === []) {
            return 0;
        }
        $migrations = $this->migrations();
        $migrations->getMetadataStorage()->ensureInitialized();
        foreach ($migrations->getMigrationRepository()->getMigrations()->getItems() as $available) {
            self::assertIsContractMigration($available->getMigration());
        }
        $latest = $migrations->getVersionAliasResolver()->resolveVersionAlias('latest');
        $plan = $migrations->getMigrationPlanCalculator()->getPlanUntilVersion($latest);
        $migrations->getMigrator()->migrate($plan, new MigratorConfiguration());

        return count($plan);
    }

    /**
     * @return bool true when each migration of the runtime is applied
     */
    public function isComplete(): bool
    {
        if ($this->migrationPaths === []) {
            return true;
        }
        $migrations = $this->migrations();
        if (!$this->connection->createSchemaManager()->tablesExist([self::VERSION_TABLE])) {
            return false;
        }

        return count($migrations->getMigrationStatusCalculator()->getNewMigrations()) === 0;
    }

    private function migrations(): DependencyFactory
    {
        $configuration = new ConfigurationArray([
            'migrations_paths' => $this->migrationPaths,
            'table_storage' => ['table_name' => self::VERSION_TABLE],
        ]);

        return DependencyFactory::fromConnection($configuration, new ExistingConnection($this->connection));
    }

    private static function assertIsContractMigration(object $migration): void
    {
        if (!$migration instanceof Migration) {
            throw ForeignMigration::ofClass($migration::class);
        }
    }
}
