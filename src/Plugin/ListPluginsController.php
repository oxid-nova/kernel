<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * GET /v1/plugins of the public contract (operation "listPlugins").
 */
final readonly class ListPluginsController
{
    public function __construct(private PluginRegistry $plugins)
    {
    }

    public function __invoke(): JsonResponse
    {
        $data = array_map(static fn (Plugin $plugin): array => $plugin->toContract(), $this->plugins->all());

        return new JsonResponse(['data' => $data]);
    }
}
