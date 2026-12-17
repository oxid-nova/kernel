<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

/**
 * The states of a registered plugin and the changes between them (architecture document, section 9.6.2).
 * This is the only place that knows which change is permitted. A plugin that is uninstalled has no state:
 * its registration is deleted.
 */
enum PluginState: string
{
    case Installed = 'installed';
    case Enabled = 'enabled';
    case Disabled = 'disabled';

    /**
     * @throws TransitionRefused when the plugin is enabled
     */
    public function enabled(): self
    {
        return match ($this) {
            self::Installed, self::Disabled => self::Enabled,
            self::Enabled => throw new TransitionRefused('The plugin is enabled.'),
        };
    }

    /**
     * @throws TransitionRefused when the plugin is not enabled
     */
    public function disabled(): self
    {
        return match ($this) {
            self::Enabled => self::Disabled,
            self::Installed, self::Disabled => throw new TransitionRefused('The plugin is not enabled.'),
        };
    }

    /**
     * Only an enabled plugin handles hooks, receives events and has active credentials.
     */
    public function isActive(): bool
    {
        return $this === self::Enabled;
    }
}
