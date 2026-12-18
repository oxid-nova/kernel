<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Api;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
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
    private const string TABLE = 'kernel_idempotency_keys';
    private const string SAVEPOINT = 'idempotency_key';
    /** The status of a key whose first request has not ended. Only its own transaction sees it. */
    private const int RUNNING = 0;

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
     * Takes the key for the request, in the transaction of the request. A second request with the key waits
     * here until that transaction ends: two equal requests at the same time have one effect.
     *
     * @param string $request what the key stands for: the same key with a different request is an error
     *
     * @return StoredResponse|null the first result of the key; null when this request is the first one
     */
    public function begin(string $clientId, string $operation, string $key, string $request): ?StoredResponse
    {
        $id = ['client_id' => $clientId, 'operation' => $operation, 'idempotency_key' => $key];
        $hash = hash('sha256', $request);
        // PostgreSQL ends a transaction after a failed statement; the savepoint keeps it.
        $this->connection->createSavepoint(self::SAVEPOINT);
        try {
            $this->connection->insert(self::TABLE, $id + [
                'request_hash' => $hash,
                'status' => self::RUNNING,
                'body' => '',
                'created_at' => UtcTime::toDatabase(UtcTime::now()),
            ]);
            $this->connection->releaseSavepoint(self::SAVEPOINT);

            return null;
        } catch (UniqueConstraintViolationException) {
            $this->connection->rollbackSavepoint(self::SAVEPOINT);
        }

        return $this->firstResult($id, $hash);
    }

    /**
     * Saves the result of the first request. A request that fails saves nothing: its transaction is rolled
     * back, and the key is free again.
     */
    public function complete(string $clientId, string $operation, string $key, StoredResponse $result): void
    {
        $this->connection->update(
            self::TABLE,
            ['status' => $result->status, 'body' => $result->body],
            ['client_id' => $clientId, 'operation' => $operation, 'idempotency_key' => $key],
        );
    }

    /**
     * @param array<string, string> $id
     */
    private function firstResult(array $id, string $hash): StoredResponse
    {
        $row = Row::orNull($this->connection->fetchAssociative(
            'SELECT request_hash, status, body FROM ' . self::TABLE
            . ' WHERE client_id = ? AND operation = ? AND idempotency_key = ?',
            array_values($id),
        ));
        if ($row === null || $row->integer('status') === self::RUNNING) {
            throw ApiProblem::conflict('The first request with this idempotency key has no result. Send it again.');
        }
        if (!hash_equals($row->string('request_hash'), $hash)) {
            throw ApiProblem::unprocessable('The idempotency key was used with a different request.');
        }

        return new StoredResponse($row->integer('status'), $row->string('body'));
    }
}
