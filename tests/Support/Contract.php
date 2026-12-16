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
        $errors = MerchantApi::version1()->responseErrors($operationId, $response->getStatusCode(), self::body($response));

        return self::text($errors);
    }

    /**
     * @return string the errors of the body against the problem details schema; empty when valid
     */
    public static function problemErrors(Response $response): string
    {
        if ($response->headers->get('Content-Type') !== 'application/problem+json') {
            return 'Content-Type is ' . $response->headers->get('Content-Type');
        }

        return self::text(MerchantApi::version1()->problemErrors(self::body($response)));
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
     * @param list<SchemaError> $errors
     */
    private static function text(array $errors): string
    {
        return implode('; ', array_map(static fn (SchemaError $e): string => $e->pointer . ': ' . $e->message, $errors));
    }
}
