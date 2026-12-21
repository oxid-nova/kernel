<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Fixtures\Module;

use OxidNova\KernelContracts\Module;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class EmptyModule implements Module
{
    public function registerServices(ContainerBuilder $container): void
    {
        $container->setParameter('fixture.empty_module_loaded', true);
    }

    public function apiOperations(): array
    {
        return [];
    }

    public function migrationPaths(): array
    {
        return [];
    }
}
