<?php

declare(strict_types=1);

use OxidNova\Kernel\Api\NotImplementedController;
use OxidNova\Kernel\Audit\ExportAuditLogController;
use OxidNova\Kernel\Auth\TokenController;
use OxidNova\Kernel\Health\HealthController;
use OxidNova\Kernel\Plugin\DisablePluginController;
use OxidNova\Kernel\Plugin\EnablePluginController;
use OxidNova\Kernel\Plugin\GetPluginController;
use OxidNova\Kernel\Plugin\ListPluginsController;
use OxidNova\Kernel\Plugin\RegisterPluginController;
use OxidNova\Kernel\Plugin\UninstallPluginController;
use OxidNova\PlatformContracts\Api\MerchantApi;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

// The routes of the kernel are the operations of "openapi/merchant-api.v1.yaml": method and path come from
// the contract, and the route name is the operationId. This file names only the controller of each
// operation that is implemented.
return static function (RoutingConfigurator $routes): void {
    $controllers = [
        'getHealth' => HealthController::class,
        'exportAuditLog' => ExportAuditLogController::class,
        'createToken' => TokenController::class,
        'registerPlugin' => RegisterPluginController::class,
        'listPlugins' => ListPluginsController::class,
        'getPlugin' => GetPluginController::class,
        'enablePlugin' => EnablePluginController::class,
        'disablePlugin' => DisablePluginController::class,
        'uninstallPlugin' => UninstallPluginController::class,
    ];
    foreach (MerchantApi::version1()->operations() as $operation) {
        $routes->add($operation->id, '/v1' . $operation->path)
            ->methods([$operation->method])
            ->controller($controllers[$operation->id] ?? NotImplementedController::class);
    }
};
