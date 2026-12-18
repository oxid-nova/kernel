<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OxidNova\Kernel\Database\Row;
use OxidNova\Kernel\Database\UtcTime;
use OxidNova\Kernel\Problem\ApiProblem;
use OxidNova\Kernel\Secret\SecretBox;

/**
 * The plugin registry of the kernel.
 */
final readonly class PluginRegistry
{
    private const string SELECT = 'SELECT id, name, version, state, base_url, manifest, revision, events_endpoint'
        . ' FROM kernel_plugins';

    private const string CHANGED = 'The plugin changed after the request read it. Read the plugin again.';

    public function __construct(private Connection $connection, private SecretBox $box)
    {
    }

    /**
     * Saves the plugin with a new signing key. The key is saved in encrypted form; the operator gets one
     * with renewSigningKey().
     *
     * @throws ApiProblem when a plugin with the name exists
     */
    public function register(Plugin $plugin): void
    {
        try {
            $this->connection->insert('kernel_plugins', [
                'id' => $plugin->id,
                'name' => $plugin->name,
                'version' => $plugin->version,
                'state' => $plugin->state->value,
                'base_url' => $plugin->baseUrl,
                'manifest' => json_encode($plugin->manifest, JSON_THROW_ON_ERROR),
                'revision' => $plugin->revision,
                'events_endpoint' => $plugin->eventsEndpoint,
                'signing_key' => $this->box->seal(self::newSigningKey()),
                'created_at' => UtcTime::toDatabase(UtcTime::now()),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ApiProblem::duplicate('/name');
        }
    }

    /**
     * @return list<Plugin> in the order of the names
     */
    public function all(): array
    {
        $rows = $this->connection->fetchAllAssociative(self::SELECT . ' ORDER BY name');

        return array_map(static fn (array $row): Plugin => self::plugin(new Row($row)), $rows);
    }

    /**
     * The plugins that handle hooks and receive events, locked for the transaction of the caller: until it
     * ends, no other request can change or remove one of them.
     *
     * @return list<Plugin>
     */
    public function lockEnabled(): array
    {
        $sql = self::SELECT . ' WHERE state = ? ORDER BY id FOR UPDATE';
        $rows = $this->connection->fetchAllAssociative($sql, [PluginState::Enabled->value]);

        return array_map(static fn (array $row): Plugin => self::plugin(new Row($row)), $rows);
    }

    public function find(string $id): ?Plugin
    {
        $row = Row::orNull($this->connection->fetchAssociative(self::SELECT . ' WHERE id = ?', [$id]));

        return $row === null ? null : self::plugin($row);
    }

    /**
     * Optimistic concurrency: the write names the revision that the caller read.
     *
     * @throws ApiProblem when another request changed or removed the plugin after the caller read it
     */
    public function changeState(Plugin $plugin, PluginState $state): Plugin
    {
        $changed = $plugin->inState($state);
        $rows = $this->connection->update(
            'kernel_plugins',
            ['state' => $changed->state->value, 'revision' => $changed->revision],
            ['id' => $plugin->id, 'revision' => $plugin->revision],
        );
        if ($rows !== 1) {
            throw ApiProblem::conflict(self::CHANGED);
        }

        return $changed;
    }

    /**
     * @throws ApiProblem when another request changed or removed the plugin after the caller read it
     */
    public function remove(Plugin $plugin): void
    {
        $rows = $this->connection->delete('kernel_plugins', ['id' => $plugin->id, 'revision' => $plugin->revision]);
        if ($rows !== 1) {
            throw ApiProblem::conflict(self::CHANGED);
        }
    }

    /**
     * Replaces the signing key of the plugin. The key before it is not valid any more.
     *
     * @return string|null the new key; null when no plugin has the name
     */
    public function renewSigningKey(string $pluginName): ?string
    {
        $key = self::newSigningKey();
        $sealed = ['signing_key' => $this->box->seal($key)];
        $rows = $this->connection->update('kernel_plugins', $sealed, ['name' => $pluginName]);

        return $rows === 1 ? $key : null;
    }

    /**
     * @return string 32 random bytes as hexadecimal text; the text is the key of the HMAC
     */
    private static function newSigningKey(): string
    {
        return bin2hex(random_bytes(32));
    }

    private static function plugin(Row $row): Plugin
    {
        $manifest = json_decode($row->string('manifest'), true, 64, JSON_THROW_ON_ERROR);

        return new Plugin(
            $row->string('id'),
            $row->string('name'),
            $row->string('version'),
            PluginState::from($row->string('state')),
            $row->string('base_url'),
            is_array($manifest) ? $manifest : [],
            $row->integer('revision'),
            $row->stringOrNull('events_endpoint'),
        );
    }
}
