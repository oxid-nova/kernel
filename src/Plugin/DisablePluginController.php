<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use OxidNova\Kernel\Api\IdempotentCall;
use OxidNova\Kernel\Api\StoredResponse;
use OxidNova\Kernel\Auth\Caller;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /v1/plugins/{pluginId}/disable of the public contract (operation "disablePlugin").
 */
final readonly class DisablePluginController
{
    public function __construct(private PluginLifecycle $lifecycle, private IdempotentCall $calls)
    {
    }

    public function __invoke(string $pluginId, Request $request): Response
    {
        $clientId = Caller::ofRequest($request)->clientId;

        return $this->calls->run($request, 'disablePlugin', $pluginId, function () use ($pluginId, $clientId) {
            return StoredResponse::json(200, $this->lifecycle->disable($pluginId, $clientId)->toContract());
        });
    }
}
