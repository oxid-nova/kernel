<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Audit;

use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Database\UtcTime;

/**
 * The audit entry of a change that the operator makes with a command of the runtime (architecture
 * document, section 16.3.3 rules 5 and 13). It is not an API call: the operation is the name of the
 * command, and the status is 0.
 */
final readonly class OperatorRecord
{
    private const int NO_HTTP_STATUS = 0;

    public function __construct(private Connection $connection)
    {
    }

    /**
     * Runs the change and writes its entry in one transaction: no change without a record.
     *
     * @template T
     *
     * @param string $command the name of the command, for example "client:disable"
     * @param string $clientId the client that the command changes
     * @param callable(): T $change
     *
     * @return T
     */
    public function change(string $command, string $clientId, callable $change): mixed
    {
        return $this->connection->transactional(function () use ($command, $clientId, $change): mixed {
            $result = $change();
            $this->connection->insert('kernel_audit_log', [
                'request_id' => bin2hex(random_bytes(16)),
                'client_id' => $clientId,
                'operation' => $command,
                'status' => self::NO_HTTP_STATUS,
                'occurred_at' => UtcTime::toDatabase(UtcTime::now()),
            ]);

            return $result;
        });
    }
}
