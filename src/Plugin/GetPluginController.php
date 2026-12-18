<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use OxidNova\Kernel\Delivery\DeliveryQueue;
use OxidNova\Kernel\Problem\ApiProblem;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * GET /v1/plugins/{pluginId} of the public contract (operation "getPlugin"). Only this operation counts
 * the waiting events of the plugin.
 */
final readonly class GetPluginController
{
    public function __construct(private PluginRegistry $plugins, private DeliveryQueue $queue)
    {
    }

    public function __invoke(string $pluginId): JsonResponse
    {
        $plugin = $this->plugins->find($pluginId) ?? throw ApiProblem::notFound();

        // The operator reads the number of waiting events before an uninstall (section 9.6.4 rule 5).
        return new JsonResponse($plugin->toContract() + ['queued_events' => $this->queue->waitingOf($plugin->id)]);
    }
}
