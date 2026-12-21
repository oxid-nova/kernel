<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Fixtures\Module;

use OxidNova\KernelContracts\Module;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * A module that names a service that is not an adapter of an operation.
 */
final class WrongAdapterModule implements Module
{
    public function registerServices(ContainerBuilder $container): void
    {
        $container->register('wrong.adapter', RequestCounter::class);
    }

    public function apiOperations(): array
    {
        return ['getProduct' => 'wrong.adapter'];
    }

    public function migrationPaths(): array
    {
        return [];
    }
}
