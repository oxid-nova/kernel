<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Auth;

use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Database\Row;
use OxidNova\Kernel\Database\UtcTime;

/**
 * Opaque access tokens. A token is 32 random bytes; the database holds only its SHA-256 hash, so a copy
 * of the database gives no usable token.
 */
final readonly class TokenStore
{
    /**
     * @param int $lifetime seconds until a token expires
     */
    public function __construct(private Connection $connection, private int $lifetime)
    {
    }

    /**
     * @param list<string> $scopes
     */
    public function issue(Client $client, array $scopes): IssuedToken
    {
        $value = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $now = UtcTime::now();
        $this->connection->insert('kernel_tokens', [
            'id' => bin2hex(random_bytes(16)),
            'token_hash' => hash('sha256', $value),
            'client_id' => $client->id,
            'scopes' => json_encode($scopes, JSON_THROW_ON_ERROR),
            'expires_at' => UtcTime::toDatabase($now->modify('+' . $this->lifetime . ' seconds')),
            'created_at' => UtcTime::toDatabase($now),
        ]);

        return new IssuedToken($value, $this->lifetime, $scopes);
    }

    /**
     * One query for each authenticated request. It also reads the state of the plugin of the client, so a
     * change of that state is effective with the next request on each node, without a cache.
     */
    public function find(string $value): ?AccessToken
    {
        $row = Row::orNull($this->connection->fetchAssociative(
            'SELECT t.id, t.client_id, t.scopes, t.expires_at, c.certificate_fingerprint, ' . Client::ACTIVITY_COLUMNS
            . ' FROM kernel_tokens t INNER JOIN kernel_clients c ON c.id = t.client_id' . Client::PLUGIN_JOIN
            . ' WHERE t.token_hash = ?',
            [hash('sha256', $value)],
        ));
        if ($row === null) {
            return null;
        }

        return new AccessToken(
            $row->string('id'),
            $row->string('client_id'),
            $row->string('certificate_fingerprint'),
            Scopes::fromJson($row->string('scopes')),
            UtcTime::fromDatabase($row->string('expires_at')),
            Client::isActiveIn($row),
        );
    }
}
