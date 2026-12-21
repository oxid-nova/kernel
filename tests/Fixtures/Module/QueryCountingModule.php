<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Fixtures\Module;

use Doctrine\DBAL\Connection;
use OxidNova\KernelContracts\Module;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Replaces the database connection of the kernel by one that counts its statements.
 */
final class QueryCountingModule implements Module
{
    public function registerServices(ContainerBuilder $container): void
    {
        $container->register(Connection::class, Connection::class)
            ->setFactory([QueryCounter::class, 'connection'])
            ->setArguments(['%env(DATABASE_URL)%']);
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
