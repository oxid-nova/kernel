<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Api;

use OxidNova\Kernel\Problem\ApiProblem;
use OxidNova\KernelContracts\Api\ApiRequest;
use OxidNova\PlatformContracts\Api\MerchantApi;
use OxidNova\PlatformContracts\Api\SchemaError;
use Symfony\Component\HttpFoundation\Request;

/**
 * The path and query parameters of a request, checked against the parameters that the contract declares
 * for the operation. A controller or a domain module gets only values that the contract permits.
 */
final readonly class CheckedParameters
{
    public function __construct(private MerchantApi $api)
    {
    }

    /**
     * @throws ApiProblem with the status 400 when a parameter breaks the contract
     */
    public function checked(Request $request): ApiRequest
    {
        $path = self::texts((array) $request->attributes->get('_route_params'));
        $query = self::texts($request->query->all());
        $errors = $this->api->parameterErrors($request->attributes->getString('_route'), $path, $query);
        if ($errors !== []) {
            throw ApiProblem::badRequest(implode(' ', array_map(
                static fn (SchemaError $error): string => sprintf('"%s": %s', $error->pointer, $error->message),
                $errors,
            )));
        }

        return new ApiRequest($path, $query);
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<string, string> the parameters that have one text value
     */
    private static function texts(array $values): array
    {
        $texts = [];
        foreach ($values as $name => $value) {
            if (is_string($value)) {
                $texts[(string) $name] = $value;
            }
        }

        return $texts;
    }
}
