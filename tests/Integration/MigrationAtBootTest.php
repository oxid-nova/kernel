<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration;

use OxidNova\Kernel\Database\Engine;
use OxidNova\Kernel\Database\UnsupportedDatabase;
use OxidNova\Kernel\Migration\ForeignMigration;
use OxidNova\Kernel\Tests\Fixtures\Module\FailingMigrationModule;
use OxidNova\Kernel\Tests\Fixtures\Module\ForeignMigrationModule;
use OxidNova\Kernel\Tests\Fixtures\Module\MigratingModule;
use OxidNova\Kernel\Tests\Support\FixtureProject;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The container start runs "kernel:migrate" before the web server. The command applies the migrations of
 * the kernel and of the domain modules. A failure ends the command with an error, so the runtime does not start.
 */
final class MigrationAtBootTest extends TestCase
{
    protected function setUp(): void
    {
        TestDatabase::reset();
        TestDatabase::giveToKernel(TestDatabase::url());
    }

    public function testFirstBootAppliesTheMigrationAndTheRuntimeIsHealthy(): void
    {
        $project = FixtureProject::create()->withModule(MigratingModule::class);

        $output = $this->migrate($project);

        // The migrations of the kernel tables and the migration of the module.
        self::assertStringContainsString((self::kernelMigrations() + 1) . ' migrations', $output);
        self::assertTrue(TestDatabase::hasTable('fixture_item'));
        $health = $project->kernel()->handle(Request::create('/v1/health'));
        self::assertStringContainsString('"status":"healthy"', (string) $health->getContent());
    }

    public function testSecondBootChangesNothing(): void
    {
        $project = FixtureProject::create()->withModule(MigratingModule::class);
        $this->migrate($project);

        self::assertStringContainsString('0 migrations', $this->migrate($project));
    }

    public function testRuntimeWithoutDomainModulesGetsTheTablesOfTheKernel(): void
    {
        $expected = self::kernelMigrations() . ' migrations applied';

        self::assertStringContainsString($expected, $this->migrate(FixtureProject::create()));
        self::assertTrue(TestDatabase::hasTable('kernel_plugins'));
    }

    public function testFailedMigrationStopsTheBoot(): void
    {
        $project = FixtureProject::create()->withModule(FailingMigrationModule::class);

        try {
            $this->migrate($project);
            self::fail('The boot continued after a failed migration.');
        } catch (\Throwable) {
            // A transaction removes the first statement where the engine can roll back a schema statement.
            // MySQL cannot: the table of the first statement stays (owner decision of 2026-12-16).
            $rolledBack = Engine::fromDsn(TestDatabase::url()) === Engine::PostgreSql;
            self::assertSame(!$rolledBack, TestDatabase::hasTable('fixture_half'));
        }

        $health = $project->kernel()->handle(Request::create('/v1/health'));
        self::assertStringContainsString('"status":"unhealthy"', (string) $health->getContent());
    }

    public function testMigrationThatDoesNotExtendTheContractClassStopsTheBoot(): void
    {
        $this->expectException(ForeignMigration::class);

        try {
            $this->migrate(FixtureProject::create()->withModule(ForeignMigrationModule::class));
        } finally {
            self::assertFalse(TestDatabase::hasTable('fixture_foreign'));
        }
    }

    public function testDsnOfAnUnsupportedEngineStopsTheBoot(): void
    {
        TestDatabase::giveToKernel('mariadb://nova:nova@127.0.0.1:3306/nova');

        $this->expectException(UnsupportedDatabase::class);

        $this->migrate(FixtureProject::create());
    }

    /**
     * @return string the output of the command
     */
    private function migrate(FixtureProject $project): string
    {
        return $project->migrate();
    }

    private static function kernelMigrations(): int
    {
        return count(glob(dirname(__DIR__, 2) . '/src/Schema/Version*.php') ?: []);
    }
}
