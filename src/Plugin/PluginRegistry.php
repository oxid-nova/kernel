<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OxidNova\Kernel\Database\Row;
use OxidNova\Kernel\Database\UtcTime;
use OxidNova\Kernel\Problem\ApiProblem;

/**
 * The plugin registry of the kernel. A plugin belongs to the client that registered it.
 */
final readonly class PluginRegistry
{
    private const string SELECT = 'SELECT id, name, version, state, base_url, manifest FROM kernel_plugins';

    public function __construct(private Connection $connection)
    {
    }

    /**
     * @throws ApiProblem when a plugin with the name exists
     */
    public function register(string $clientId, Plugin $plugin): void
    {
        try {
            $this->connection->insert('kernel_plugins', [
                'id' => $plugin->id,
                'client_id' => $clientId,
                'name' => $plugin->name,
                'version' => $plugin->version,
                'state' => $plugin->state,
                'base_url' => $plugin->baseUrl,
                'manifest' => json_encode($plugin->manifest, JSON_THROW_ON_ERROR),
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

    public function find(string $id): ?Plugin
    {
        $row = Row::orNull($this->connection->fetchAssociative(self::SELECT . ' WHERE id = ?', [$id]));

        return $row === null ? null : self::plugin($row);
    }

    private static function plugin(Row $row): Plugin
    {
        $manifest = json_decode($row->string('manifest'), true, 64, JSON_THROW_ON_ERROR);

        return new Plugin(
            $row->string('id'),
            $row->string('name'),
            $row->string('version'),
            $row->string('state'),
            $row->string('base_url'),
            is_array($manifest) ? $manifest : [],
        );
    }
}
