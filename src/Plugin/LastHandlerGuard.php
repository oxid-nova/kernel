<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use OxidNova\Kernel\Problem\ApiProblem;

/**
 * A plugin cannot be uninstalled and cannot be disabled while it is the only enabled handler of a hook with
 * failure mode "closed" (architecture document, section 9.6.4 rule 6). The operator must first enable a
 * different handler.
 *
 * The check locks the enabled plugins until the transaction of the request ends. Two requests that
 * take away the two last handlers of a hook at the same time cannot both pass.
 */
final readonly class LastHandlerGuard
{
    public function __construct(private PluginRegistry $plugins)
    {
    }

    /**
     * @throws ApiProblem when the platform would be without a handler of a closed hook
     */
    public function check(Plugin $plugin): void
    {
        $closed = $plugin->state->isActive() ? $plugin->hooks()->closed() : [];
        if ($closed === []) {
            return;
        }
        $handled = [];
        foreach ($this->plugins->lockEnabled() as $other) {
            $handled = $other->id === $plugin->id ? $handled : [...$handled, ...$other->hooks()->all()];
        }
        if (array_diff($closed, $handled) !== []) {
            throw ApiProblem::conflict('The plugin is the only enabled handler of a hook with failure mode "closed".');
        }
    }
}
