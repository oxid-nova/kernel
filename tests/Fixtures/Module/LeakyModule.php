<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Fixtures\Module;

use OxidNova\KernelContracts\Module;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class LeakyModule implements Module
{
    public function registerServices(ContainerBuilder $container): void
    {
        $container->register(LeakyRequestCounter::class)
            ->setAutoconfigured(true)
            ->addTag('kernel.event_listener', ['event' => 'kernel.response']);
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
