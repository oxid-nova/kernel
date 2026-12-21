<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Fixtures\Module;

use OxidNova\KernelContracts\Module;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * A module that names a service that it does not register.
 */
final class MissingAdapterModule implements Module
{
    public function registerServices(ContainerBuilder $container): void
    {
        $container->getParameterBag();
    }

    public function apiOperations(): array
    {
        return ['getProduct' => 'missing.adapter'];
    }

    public function migrationPaths(): array
    {
        return [];
    }
}
