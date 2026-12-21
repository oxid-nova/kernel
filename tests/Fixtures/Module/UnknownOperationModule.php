<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Fixtures\Module;

use OxidNova\KernelContracts\Module;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * A module that names an operation that the contract does not have.
 */
final class UnknownOperationModule implements Module
{
    public function registerServices(ContainerBuilder $container): void
    {
        $container->register(ProductStub::class, ProductStub::class);
    }

    public function apiOperations(): array
    {
        return ['getUnicorn' => ProductStub::class];
    }

    public function migrationPaths(): array
    {
        return [];
    }
}
