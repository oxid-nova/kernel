<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Fixtures\Module;

use OxidNova\KernelContracts\Module;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * A module that implements one operation of the public API.
 */
final class ProductModule implements Module
{
    public function registerServices(ContainerBuilder $container): void
    {
        $container->register(ProductStub::class, ProductStub::class);
    }

    public function apiOperations(): array
    {
        return ['getProduct' => ProductStub::class];
    }

    public function migrationPaths(): array
    {
        return [];
    }
}
