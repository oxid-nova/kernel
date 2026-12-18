<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration;

use OxidNova\Kernel\Tests\Support\FixtureProject;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the kernel after each migration, on the engine that DATABASE_URL selects.
 */
final class SchemaTest extends TestCase
{
    protected function setUp(): void
    {
        TestDatabase::reset();
        TestDatabase::giveToKernel(TestDatabase::url());
        FixtureProject::create()->migrate();
    }

    /**
     * Story D-9: release 0.4.0 stopped to write the column; this release removes it with its foreign key.
     */
    public function testPluginTableHasNoOwnerColumnAndNoLinkToTheClients(): void
    {
        $manager = TestDatabase::connect()->createSchemaManager();
        $table = $manager->introspectTable('kernel_plugins');
        $columns = array_map(
            static fn ($column): string => $column->getObjectName()->toString(),
            $table->getColumns(),
        );

        self::assertNotContains('client_id', $columns);
        self::assertContains('events_endpoint', $columns);
        self::assertContains('signing_key', $columns);
        self::assertSame([], $table->getForeignKeys());
    }

    public function testDeliveryTablesExist(): void
    {
        self::assertTrue(TestDatabase::hasTable('kernel_subscriptions'));
        self::assertTrue(TestDatabase::hasTable('kernel_deliveries'));
    }
}
