<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use Closure;
use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Auth\ClientRegistry;
use OxidNova\Kernel\Problem\ApiProblem;

/**
 * Enable, disable and uninstall of a registered plugin on a live system (architecture document, section
 * 9.6). The platform loads no code of a plugin, so a change is a change of the registration only.
 */
final readonly class PluginLifecycle
{
    public function __construct(
        private PluginRegistry $plugins,
        private UninstallGuard $guard,
        private ClientRegistry $clients,
        private Connection $connection,
    ) {
    }

    public function enable(string $pluginId): Plugin
    {
        return $this->change($pluginId, static fn (PluginState $state): PluginState => $state->enabled());
    }

    public function disable(string $pluginId): Plugin
    {
        return $this->change($pluginId, static fn (PluginState $state): PluginState => $state->disabled());
    }

    /**
     * Deletes the registration and revokes the credentials of the module: its clients and their tokens.
     * The data of the merchant application stays.
     */
    public function uninstall(string $pluginId): void
    {
        $plugin = $this->plugins->find($pluginId) ?? throw ApiProblem::notFound();
        $this->guard->check($plugin);
        $this->connection->transactional(function () use ($plugin): void {
            $this->plugins->remove($plugin);
            $this->clients->removeClientsOfPlugin($plugin->name);
        });
    }

    /**
     * @param Closure(PluginState): PluginState $next the state machine gives the next state or refuses
     */
    private function change(string $pluginId, Closure $next): Plugin
    {
        $plugin = $this->plugins->find($pluginId) ?? throw ApiProblem::notFound();
        try {
            $state = $next($plugin->state);
        } catch (TransitionRefused $refusal) {
            throw ApiProblem::conflict($refusal->getMessage());
        }

        return $this->plugins->changeState($plugin, $state);
    }
}
