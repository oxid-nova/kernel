<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use Symfony\Component\HttpFoundation\Response;

/**
 * DELETE /v1/plugins/{pluginId} of the public contract (operation "uninstallPlugin").
 */
final readonly class UninstallPluginController
{
    public function __construct(private PluginLifecycle $lifecycle)
    {
    }

    public function __invoke(string $pluginId): Response
    {
        $this->lifecycle->uninstall($pluginId);

        return new Response('', 204);
    }
}
