<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Health;

/**
 * The values of "status" in the response of GET /v1/health that the kernel reports.
 */
enum HealthStatus: string
{
    case Healthy = 'healthy';
    case Unhealthy = 'unhealthy';
}
