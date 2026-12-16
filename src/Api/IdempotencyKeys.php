<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Api;

use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Database\Row;
use OxidNova\Kernel\Database\UtcTime;
use OxidNova\Kernel\Problem\ApiProblem;
use Symfony\Component\HttpFoundation\Request;

/**
 * The header "Idempotency-Key" of a POST request (Appendix A.5). The same key of the same client with the
 * same body returns the first result; with a different body it is an error. The header is optional.
 */
final readonly class IdempotencyKeys
{
    private const string HEADER = 'Idempotency-Key';

    public function __construct(private Connection $connection)
    {
    }

    /**
     * @return string|null the key of the request; null without the header
     */
    public static function keyOf(Request $request): ?string
    {
        $key = $request->headers->get(self::HEADER);
        if ($key !== null && preg_match('/^[\x21-\x7e]{8,128}$/', $key) !== 1) {
            throw ApiProblem::unprocessable('The idempotency key must have 8 to 128 visible ASCII characters.');
        }

        return $key;
    }

    /**
     * @return StoredResponse|null the first result of the key; null when the key is new
     */
    public function firstResult(string $clientId, string $operation, string $key, string $body): ?StoredResponse
    {
        $row = Row::orNull($this->connection->fetchAssociative(
            'SELECT request_hash, status, body FROM kernel_idempotency_keys'
            . ' WHERE client_id = ? AND operation = ? AND idempotency_key = ?',
            [$clientId, $operation, $key],
        ));
        if ($row === null) {
            return null;
        }
        if (!hash_equals($row->string('request_hash'), hash('sha256', $body))) {
            throw ApiProblem::unprocessable('The idempotency key was used with a different request.');
        }

        return new StoredResponse($row->integer('status'), $row->string('body'));
    }

    public function remember(
        string $clientId,
        string $operation,
        string $key,
        string $body,
        StoredResponse $result,
    ): void {
        $this->connection->insert('kernel_idempotency_keys', [
            'client_id' => $clientId,
            'operation' => $operation,
            'idempotency_key' => $key,
            'request_hash' => hash('sha256', $body),
            'status' => $result->status,
            'body' => $result->body,
            'created_at' => UtcTime::toDatabase(UtcTime::now()),
        ]);
    }
}
