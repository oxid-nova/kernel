<?php

declare(strict_types=1);

use OxidNova\Kernel\Health\HealthController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

// The routes of the kernel. Each one is an operation of "openapi/merchant-api.v1.yaml"; the route name is
// the operationId.
return static function (RoutingConfigurator $routes): void {
    $routes->add('getHealth', '/v1/health')->controller(HealthController::class)->methods(['GET']);
};
