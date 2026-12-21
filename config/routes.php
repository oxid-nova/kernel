<?php

declare(strict_types=1);

use OxidNova\Kernel\Api\KernelOperations;
use OxidNova\Kernel\Api\ModuleOperationController;
use OxidNova\PlatformContracts\Api\MerchantApi;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

// The routes of the kernel are the operations of "openapi/merchant-api.v1.yaml": method and path come from
// the contract, and the route name is the operationId. The kernel implements the operations of
// "KernelOperations"; a domain module implements each other one (Module::apiOperations()).
return static function (RoutingConfigurator $routes): void {
    foreach (MerchantApi::version1()->operations() as $operation) {
        $routes->add($operation->id, '/v1' . $operation->path)
            ->methods([$operation->method])
            ->controller(KernelOperations::CONTROLLERS[$operation->id] ?? ModuleOperationController::class);
    }
};
