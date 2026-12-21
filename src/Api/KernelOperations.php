<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Api;

use OxidNova\Kernel\Audit\ExportAuditLogController;
use OxidNova\Kernel\Auth\TokenController;
use OxidNova\Kernel\Health\HealthController;
use OxidNova\Kernel\Plugin\DisablePluginController;
use OxidNova\Kernel\Plugin\EnablePluginController;
use OxidNova\Kernel\Plugin\GetPluginController;
use OxidNova\Kernel\Plugin\ListPluginsController;
use OxidNova\Kernel\Plugin\RegisterPluginController;
use OxidNova\Kernel\Plugin\UninstallPluginController;

/**
 * The operations of the public contract that the kernel implements itself: the platform services that
 * are no business logic (architecture document, section 6.1). A domain module implements each other one.
 */
final class KernelOperations
{
    /** operationId of the OpenAPI file => controller */
    public const array CONTROLLERS = [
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
}
