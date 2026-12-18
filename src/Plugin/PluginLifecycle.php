<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use Closure;
use OxidNova\Kernel\Auth\ClientRegistry;
use OxidNova\Kernel\Delivery\DeliveryQueue;
use OxidNova\Kernel\Delivery\Subscriptions;
use OxidNova\Kernel\Problem\ApiProblem;
use OxidNova\KernelContracts\EventRecorder;

/**
 * Registration, enable, disable and uninstall of a plugin on a live system (architecture document, section
 * 9.6). The platform loads no code of a plugin, so a change is a change of the registration only.
 *
 * Each accepted change records the event "plugin.state_changed@1" (rule 5). The change and its event are
 * saved in the transaction of the request.
 */
final readonly class PluginLifecycle
{
    private const string EVENT = 'plugin.state_changed';
    /** The values of the event for "no plugin": before the registration and after the uninstall. */
    private const string NONE = 'none';
    private const string UNINSTALLED = 'uninstalled';

    public function __construct(
        private PluginRegistry $plugins,
        private LastHandlerGuard $guard,
        private ClientRegistry $clients,
        private EventRecorder $events,
        private Subscriptions $subscriptions,
        private DeliveryQueue $queue,
    ) {
    }

    /**
     * @param string $changedBy the client that makes the change
     *
     * @throws ApiProblem when a plugin with the name exists
     */
    public function install(Plugin $plugin, string $changedBy): void
    {
        $this->plugins->register($plugin);
        $this->subscriptions->save($plugin);
        $this->recordChange($plugin->id, self::NONE, $plugin->state->value, $changedBy);
    }

    public function enable(string $pluginId, string $changedBy): Plugin
    {
        return $this->change($pluginId, static fn (PluginState $state): PluginState => $state->enabled(), $changedBy);
    }

    public function disable(string $pluginId, string $changedBy): Plugin
    {
        return $this->change($pluginId, static fn (PluginState $state): PluginState => $state->disabled(), $changedBy);
    }

    /**
     * Deletes the registration with its subscriptions and its event queue, and revokes the credentials of
     * the module: its clients and their tokens. The data of the merchant application stays.
     */
    public function uninstall(string $pluginId, string $changedBy): void
    {
        $plugin = $this->plugins->find($pluginId) ?? throw ApiProblem::notFound();
        $this->guard->check($plugin);
        $this->plugins->remove($plugin);
        $this->subscriptions->removeOf($plugin->id);
        $this->queue->removeOf($plugin->id);
        $this->clients->removeClientsOfPlugin($plugin->name);
        $this->recordChange($plugin->id, $plugin->state->value, self::UNINSTALLED, $changedBy);
    }

    /**
     * @param Closure(PluginState): PluginState $next the state machine gives the next state or refuses
     */
    private function change(string $pluginId, Closure $next, string $changedBy): Plugin
    {
        $plugin = $this->plugins->find($pluginId) ?? throw ApiProblem::notFound();
        try {
            $state = $next($plugin->state);
        } catch (TransitionRefused $refusal) {
            throw ApiProblem::conflict($refusal->getMessage());
        }
        if (!$state->isActive()) {
            $this->guard->check($plugin);
        }
        $changed = $this->plugins->changeState($plugin, $state);
        // Events of a subscription that says "discard" do not wait for a plugin that is disabled.
        $this->queue->discardOf($plugin->id);
        $this->recordChange($plugin->id, $plugin->state->value, $state->value, $changedBy);

        return $changed;
    }

    private function recordChange(string $pluginId, string $previousState, string $state, string $changedBy): void
    {
        $this->events->record(self::EVENT, 1, [
            'plugin_id' => $pluginId,
            'previous_state' => $previousState,
            'state' => $state,
            'changed_by' => $changedBy,
        ]);
    }
}
