<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Support;

use OxidNova\PlatformContracts\Api\MerchantApi;
use OxidNova\PlatformContracts\Api\SchemaError;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checks a response of the kernel against the public contracts, with the reader of oxid-nova/platform-contracts.
 */
final class Contract
{
    /**
     * @return string the errors of the body against the schema of the operation and the status; empty when valid
     */
    public static function responseErrors(string $operationId, Response $response): string
    {
        $status = $response->getStatusCode();

        return self::text(MerchantApi::version1()->responseErrors($operationId, $status, self::document($response)));
    }

    /**
     * @return string the errors of the body against the problem details schema; empty when valid
     */
    public static function problemErrors(Response $response): string
    {
        if ($response->headers->get('Content-Type') !== 'application/problem+json') {
            return 'Content-Type is ' . $response->headers->get('Content-Type');
        }

        return self::text(MerchantApi::version1()->problemErrors(self::document($response)));
    }

    /**
     * @return array<array-key, mixed>
     */
    public static function body(Response $response): array
    {
        $body = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        return is_array($body) ? $body : [];
    }

    /**
     * The body with objects for JSON objects: as an array, an empty JSON object is the same as an empty list.
     */
    private static function document(Response $response): mixed
    {
        return json_decode((string) $response->getContent(), false, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<SchemaError> $errors
     */
    private static function text(array $errors): string
    {
        $lines = array_map(static fn (SchemaError $error): string => $error->pointer . ': ' . $error->message, $errors);

        return implode('; ', $lines);
    }
}
