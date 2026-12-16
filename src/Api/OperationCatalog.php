<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Api;

use OxidNova\PlatformContracts\Api\MerchantApi;
use OxidNova\PlatformContracts\Api\Operation;

/**
 * The operations of the public contract. The name of a route is the operationId, so this catalog tells
 * what a caller must show for a request. The service container holds the list in compiled form: a worker
 * does not read the OpenAPI file to authenticate a request.
 */
final readonly class OperationCatalog
{
    /**
     * @param array<string, array{string, string, bool, bool, list<string>}> $operations compiled form
     */
    public function __construct(private array $operations)
    {
    }

    /**
     * @return array<string, array{string, string, bool, bool, list<string>}> the compiled form of each operation
     */
    public static function compile(MerchantApi $api): array
    {
        return array_map(static fn (Operation $operation): array => [
            $operation->method,
            $operation->path,
            $operation->needsClientCertificate,
            $operation->needsToken,
            $operation->scopes,
        ], $api->operations());
    }

    /**
     * @return Operation|null null when the name is not an operation: the request has no route
     */
    public function find(?string $operationId): ?Operation
    {
        $compiled = $this->operations[$operationId ?? ''] ?? null;

        return $compiled === null ? null : new Operation((string) $operationId, ...$compiled);
    }
}
