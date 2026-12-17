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
     *
     * @throws ClientNotCreated when the ID or the certificate belongs to an existing client
     */
    public function create(string $id, string $fingerprint, array $scopes): void
    {
        try {
            $this->connection->insert('kernel_clients', [
                'id' => $id,
                'certificate_fingerprint' => $fingerprint,
                'scopes' => json_encode($scopes, JSON_THROW_ON_ERROR),
                'created_at' => UtcTime::toDatabase(UtcTime::now()),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new ClientNotCreated('A client with this ID or with this certificate exists.');
        }
    }

    public function ownerOf(string $fingerprint): ?Client
    {
        $row = Row::orNull($this->connection->fetchAssociative(
            'SELECT id, scopes FROM kernel_clients WHERE certificate_fingerprint = ?',
            [$fingerprint],
        ));

        return $row === null ? null : new Client($row->string('id'), Scopes::fromJson($row->string('scopes')));
    }
}
