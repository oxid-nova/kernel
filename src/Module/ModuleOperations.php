<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Module;

use OxidNova\Kernel\Api\KernelOperations;
use OxidNova\Kernel\Api\ModuleOperationController;
use OxidNova\KernelContracts\Module;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The operations of the public API that the domain modules of a runtime implement. One operation has one
 * implementation: an operation of the kernel, an operation that the contract does not have, or an operation
 * that two modules name stops the boot.
 */
final class ModuleOperations
{
    /**
     * Gives the adapters of the modules to the controller of the module operations.
     *
     * @param list<Module> $modules
     * @param list<string> $contract the operationId of each operation of the contract
     */
    public static function register(ContainerBuilder $container, array $modules, array $contract): void
    {
        $adapters = array_map(
            static fn (string $service): Reference => new Reference($service),
            self::adapters($modules, $contract),
        );
        $container->getDefinition(ModuleOperationController::class)
            ->setArgument('$adapters', ServiceLocatorTagPass::register($container, $adapters));
    }

    /**
     * @param list<Module> $modules
     * @param list<string> $contract
     *
     * @return array<string, string> operationId => ID of the adapter service
     */
    private static function adapters(array $modules, array $contract): array
    {
        $adapters = [];
        foreach ($modules as $module) {
            foreach ($module->apiOperations() as $operation => $service) {
                self::check($module, $operation, $contract, $adapters);
                $adapters[$operation] = $service;
            }
        }

        return $adapters;
    }

    /**
     * @param list<string> $contract
     * @param array<string, string> $taken
     */
    private static function check(Module $module, string $operation, array $contract, array $taken): void
    {
        $reason = match (true) {
            array_key_exists($operation, KernelOperations::CONTROLLERS) => 'the kernel implements',
            !in_array($operation, $contract, true) => 'the public contract does not have',
            array_key_exists($operation, $taken) => 'another module implements',
            default => null,
        };
        if ($reason !== null) {
            $text = sprintf('%s the operation "%s" that the module names.', $reason, $operation);

            throw ModuleNotLoadable::because($module::class, $text);
        }
    }
}
