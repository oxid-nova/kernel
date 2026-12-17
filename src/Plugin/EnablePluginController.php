<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use OxidNova\Kernel\Auth\Caller;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * POST /v1/plugins/{pluginId}/enable of the public contract (operation "enablePlugin").
 */
final readonly class EnablePluginController
{
    public function __construct(private PluginLifecycle $lifecycle)
    {
    }

    public function __invoke(string $pluginId, Request $request): JsonResponse
    {
        $plugin = $this->lifecycle->enable($pluginId, Caller::ofRequest($request)->clientId);

        return new JsonResponse($plugin->toContract());
    }
}
