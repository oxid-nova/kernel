<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use OxidNova\Kernel\Problem\ApiProblem;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * GET /v1/plugins/{pluginId} of the public contract (operation "getPlugin").
 */
final readonly class GetPluginController
{
    public function __construct(private PluginRegistry $plugins)
    {
    }

    public function __invoke(string $pluginId): JsonResponse
    {
        $plugin = $this->plugins->find($pluginId) ?? throw ApiProblem::notFound();

        return new JsonResponse($plugin->toContract());
    }
}
