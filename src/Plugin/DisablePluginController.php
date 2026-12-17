<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * POST /v1/plugins/{pluginId}/disable of the public contract (operation "disablePlugin").
 */
final readonly class DisablePluginController
{
    public function __construct(private PluginLifecycle $lifecycle)
    {
    }

    public function __invoke(string $pluginId): JsonResponse
    {
        return new JsonResponse($this->lifecycle->disable($pluginId)->toContract());
    }
}
