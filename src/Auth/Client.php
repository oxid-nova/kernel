<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Auth;

use OxidNova\Kernel\Database\Row;
use OxidNova\Kernel\Plugin\PluginState;

/**
 * An API client. A client that is linked to a plugin is the client of a merchant module: its credentials
 * follow the state of the plugin (architecture document, section 9.6.2).
 */
final readonly class Client
{
    /** The columns that decide if a client is active, for a query that joins the plugin "p" of the client "c". */
    public const string ACTIVITY_COLUMNS = 'c.plugin_name, c.disabled_at, p.state AS plugin_state';

    public const string PLUGIN_JOIN = ' LEFT JOIN kernel_plugins p ON p.name = c.plugin_name';

    /**
     * @param list<string> $scopes the scopes that a token of the client may hold
     * @param bool $active false: the client gets no token, and its tokens are not valid
     */
    public function __construct(public string $id, public array $scopes, public bool $active)
    {
    }

    /**
     * A client that the operator disabled is not active. Of the other clients, a client without a plugin is
     * active, and the client of a plugin is active while the plugin is enabled.
     *
     * @param Row $row a row with the columns of ACTIVITY_COLUMNS
     */
    public static function isActiveIn(Row $row): bool
    {
        if ($row->stringOrNull('disabled_at') !== null) {
            return false;
        }
        if ($row->stringOrNull('plugin_name') === null) {
            return true;
        }

        return PluginState::tryFrom((string) $row->stringOrNull('plugin_state'))?->isActive() === true;
    }
}
