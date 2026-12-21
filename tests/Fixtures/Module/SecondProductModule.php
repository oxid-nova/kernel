<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Fixtures\Module;

use OxidNova\KernelContracts\Module;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * A second module that names the operation "getProduct", which ProductModule implements.
 */
final class SecondProductModule implements Module
{
    public function registerServices(ContainerBuilder $container): void
    {
        $container->register('second.product', ProductStub::class);
    }

    public function apiOperations(): array
    {
        return ['getProduct' => 'second.product'];
    }

    public function migrationPaths(): array
    {
        return [];
    }
}
