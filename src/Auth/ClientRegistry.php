<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Auth;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OxidNova\Kernel\Database\Row;
use OxidNova\Kernel\Database\UtcTime;

/**
 * The API clients of the installation. A client is known by the fingerprint of its certificate; the
 * certificate itself is not stored.
 */
final readonly class ClientRegistry
{
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @param list<string> $scopes
     * @param string|null $pluginName the plugin of a merchant module; null for a client of the operator
     *
     * @throws ClientNotCreated when the ID or the certificate belongs to an existing client
     */
    public function create(string $id, string $fingerprint, array $scopes, ?string $pluginName): void
    {
        try {
            $this->connection->insert('kernel_clients', [
                'id' => $id,
                'certificate_fingerprint' => $fingerprint,
                'scopes' => json_encode($scopes, JSON_THROW_ON_ERROR),
                'plugin_name' => $pluginName,
                'created_at' => UtcTime::toDatabase(UtcTime::now()),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new ClientNotCreated('A client with this ID or with this certificate exists.');
        }
    }

    public function ownerOf(string $fingerprint): ?Client
    {
        $row = Row::orNull($this->connection->fetchAssociative(
            'SELECT c.id, c.scopes, ' . Client::ACTIVITY_COLUMNS . ' FROM kernel_clients c' . Client::PLUGIN_JOIN
            . ' WHERE c.certificate_fingerprint = ?',
            [$fingerprint],
        ));
        if ($row === null) {
            return null;
        }

        return new Client($row->string('id'), Scopes::fromJson($row->string('scopes')), Client::isActiveIn($row));
    }

    /**
     * Revokes the credentials of a merchant module: its clients and their tokens.
     */
    public function removeClientsOfPlugin(string $pluginName): void
    {
        $this->connection->executeStatement(
            'DELETE FROM kernel_tokens WHERE client_id IN (SELECT id FROM kernel_clients WHERE plugin_name = ?)',
            [$pluginName],
        );
        $this->connection->delete('kernel_clients', ['plugin_name' => $pluginName]);
    }
}
