<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration;

use OxidNova\Kernel\Tests\Fixtures\Module\EmptyModule;
use OxidNova\Kernel\Tests\Fixtures\Module\MigratingModule;
use OxidNova\Kernel\Tests\Support\Contract;
use OxidNova\Kernel\Tests\Support\FixtureProject;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /v1/health of the public contract (operation "getHealth"), through the real kernel and a real database.
 */
final class HealthEndpointTest extends TestCase
{
    protected function setUp(): void
    {
        TestDatabase::reset();
        TestDatabase::giveToKernel(TestDatabase::url());
    }

    public function testRuntimeWithAReachableDatabaseIsHealthy(): void
    {
        $response = $this->health(FixtureProject::create());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        self::assertSame('', Contract::responseErrors('getHealth', $response));
        $body = self::body($response);
        self::assertSame('healthy', $body['status']);
        self::assertSame(['v1'], $body['api_versions']);
        self::assertIsString($body['kernel_version']);
        self::assertNotSame('', $body['kernel_version']);
    }

    public function testRuntimeWithoutDomainModulesHasNoDomainVersion(): void
    {
        self::assertArrayNotHasKey('domain_version', self::body($this->health(FixtureProject::create())));
    }

    public function testDomainVersionIsTheVersionOfTheDomainModules(): void
    {
        $response = $this->health(FixtureProject::create()->withModule(EmptyModule::class));

        self::assertSame('3.4.0', self::body($response)['domain_version']);
        self::assertSame('', Contract::responseErrors('getHealth', $response));
    }

    public function testRuntimeIsUnhealthyWhenTheDatabaseDoesNotAnswer(): void
    {
        TestDatabase::giveToKernel(TestDatabase::unreachableUrl());

        $response = FixtureProject::create()->kernel()->handle(Request::create('/v1/health'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('unhealthy', self::body($response)['status']);
        self::assertSame('', Contract::responseErrors('getHealth', $response));
    }

    public function testRuntimeIsUnhealthyUntilTheMigrationsAreComplete(): void
    {
        $project = FixtureProject::create()->withModule(MigratingModule::class);

        $response = $project->kernel()->handle(Request::create('/v1/health'));

        self::assertSame('unhealthy', self::body($response)['status']);
    }

    /**
     * The image is immutable: migrations that are complete stay complete while the worker lives. A worker
     * computes the state of the migrations one time, not for each health request.
     */
    public function testWorkerDoesNotReadTheMigrationStateAgainAfterItWasComplete(): void
    {
        $project = FixtureProject::create();
        $project->migrate();
        $kernel = $project->kernel();
        self::assertSame('healthy', self::body($kernel->handle(Request::create('/v1/health')))['status']);
        $connection = TestDatabase::connect();
        $connection->executeStatement('DROP TABLE kernel_migration_versions');
        $connection->close();

        self::assertSame('healthy', self::body($kernel->handle(Request::create('/v1/health')))['status']);
        self::assertSame('unhealthy', self::body($project->kernel()->handle(Request::create('/v1/health')))['status']);
    }

    public function testRuntimeGetsANewConnectionWhenTheDatabaseClosedTheOldOne(): void
    {
        $project = FixtureProject::create();
        $project->migrate();
        $kernel = $project->kernel();
        self::assertSame('healthy', self::body($kernel->handle(Request::create('/v1/health')))['status']);

        self::closeEachOtherConnection();

        self::assertSame('healthy', self::body($kernel->handle(Request::create('/v1/health')))['status']);
    }

    /**
     * The health of a runtime whose container start applied the migrations.
     */
    private function health(FixtureProject $project): Response
    {
        $project->migrate();

        return $project->kernel()->handle(Request::create('/v1/health'));
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function body(Response $response): array
    {
        $body = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return $body;
    }

    /**
     * Ends each connection of the test user except the one that sends the statement, as a database does
     * after its idle timeout.
     */
    private static function closeEachOtherConnection(): void
    {
        $admin = TestDatabase::connect();
        $isMySql = str_starts_with(TestDatabase::url(), 'mysql');
        $others = $isMySql
            ? 'SELECT id FROM information_schema.processlist WHERE id <> CONNECTION_ID() AND user = CURRENT_USER()'
            : 'SELECT pid FROM pg_stat_activity WHERE pid <> pg_backend_pid() AND usename = CURRENT_USER';
        foreach ($admin->fetchFirstColumn($others) as $id) {
            self::assertIsNumeric($id);
            $admin->executeStatement($isMySql ? 'KILL ' . (int) $id : 'SELECT pg_terminate_backend(' . (int) $id . ')');
        }
        $admin->close();
    }
}
