<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * POST /v1/plugins/{pluginId}/enable of the public contract (operation "enablePlugin").
 */
final readonly class EnablePluginController
{
    public function __construct(private PluginLifecycle $lifecycle)
    {
    }

    public function __invoke(string $pluginId): JsonResponse
    {
        return new JsonResponse($this->lifecycle->enable($pluginId)->toContract());
    }
}
