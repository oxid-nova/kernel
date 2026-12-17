<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Audit;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DatabaseFailure;
use OxidNova\Kernel\Api\OperationCatalog;
use OxidNova\Kernel\Auth\Caller;
use OxidNova\Kernel\Database\RequestTransaction;
use OxidNova\Kernel\Database\UtcTime;
use OxidNova\Kernel\Plugin\Plugin;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Writes one entry for each API call (section 16.3.3 rule 13): the request ID, the client, the token, the
 * operation, the plugin that the call names, and the status. Identifiers only: no body, no token value, no certificate.
 *
 * A call to an operation that the contract declares without security (the health check) is not a call of a
 * client and has no entry. An entry that cannot be written fails the request: no call without a record.
 * The entry of a successful state change is saved in the transaction of the change: no change without a record.
 */
final readonly class AuditLog
{
    private const string HEADER = 'X-Request-Id';

    public function __construct(
        private Connection $connection,
        private RequestTransaction $transaction,
        private OperationCatalog $operations,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        $route = $request->attributes->get('_route');
        $operation = $this->operations->find(is_string($route) ? $route : null);
        $isCallOfAClient = $operation === null || $operation->needsClientCertificate;
        $requestId = bin2hex(random_bytes(16));
        $status = $event->getResponse()->getStatusCode();
        try {
            $record = fn () => $isCallOfAClient && $this->write($requestId, $request, $operation?->id, $status);
            $this->transaction->end($status < 400, $record);
        } catch (DatabaseFailure $failure) {
            $this->logger->error('Audit log: the entry was not written ({class}).', ['class' => $failure::class]);
            $event->setResponse(self::failure());
        }
        if ($isCallOfAClient) {
            $event->getResponse()->headers->set(self::HEADER, $requestId);
        }
    }

    private function write(string $requestId, Request $request, ?string $operationId, int $status): bool
    {
        $caller = Caller::find($request);
        $this->connection->insert('kernel_audit_log', [
            'request_id' => $requestId,
            'client_id' => $caller?->clientId,
            'token_id' => $caller?->tokenId,
            'operation' => $operationId,
            'plugin_id' => self::pluginOf($request),
            'status' => $status,
            'occurred_at' => UtcTime::toDatabase(UtcTime::now()),
        ]);

        return true;
    }

    /**
     * The plugin that the call names. The audit log of a plugin is the record of its state changes
     * (architecture document, section 9.6.4 rule 8).
     */
    private static function pluginOf(Request $request): ?string
    {
        $pluginId = $request->attributes->get(Plugin::REQUEST_ATTRIBUTE);

        return is_string($pluginId) && preg_match('/^[0-9a-f]{32}$/', $pluginId) === 1 ? $pluginId : null;
    }

    private static function failure(): JsonResponse
    {
        $problem = ['type' => 'about:blank', 'title' => 'Internal Server Error', 'status' => 500];

        return new JsonResponse($problem, 500, ['Content-Type' => 'application/problem+json']);
    }
}
