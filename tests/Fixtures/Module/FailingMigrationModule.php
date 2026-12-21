<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Fixtures\Module;

use OxidNova\KernelContracts\Module;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class FailingMigrationModule implements Module
{
    public function registerServices(ContainerBuilder $container): void
    {
    }

    public function apiOperations(): array
    {
        return [];
    }

    public function migrationPaths(): array
    {
        return ['OxidNova\\Kernel\\Tests\\Fixtures\\FailingMigrations' => dirname(__DIR__) . '/FailingMigrations'];
    }
}
