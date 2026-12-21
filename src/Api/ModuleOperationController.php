<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Api;

use LogicException;
use OxidNova\Kernel\Problem\ApiProblem;
use OxidNova\KernelContracts\Api\ApiOperation;
use OxidNova\KernelContracts\Api\ApiRequest;
use OxidNova\KernelContracts\Api\ApiResult;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * The controller of each operation of the contract that the kernel does not implement itself. The operation
 * has a route, so that authentication and scopes protect it as the contract says. The adapter of a domain
 * module does the work; an operation that no module of the runtime implements answers 501.
 */
final readonly class ModuleOperationController
{
    /**
     * @param ContainerInterface $adapters operationId => the adapter that a module registered
     */
    public function __construct(private ContainerInterface $adapters)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $operation = $request->attributes->getString('_route');
        if (!$this->adapters->has($operation)) {
            throw ApiProblem::notImplemented();
        }
        $adapter = $this->adapters->get($operation);
        if (!$adapter instanceof ApiOperation) {
            // ModuleOperations::register checks the class of each adapter when the container is built.
            throw new LogicException('The adapter of the operation ' . $operation . ' is not an ApiOperation.');
        }

        return self::response($adapter->handle(new ApiRequest(
            self::texts((array) $request->attributes->get('_route_params')),
            self::texts($request->query->all()),
        )));
    }

    private static function response(ApiResult $result): JsonResponse
    {
        return match ($result->status) {
            200 => new JsonResponse($result->body),
            400 => throw ApiProblem::badRequest((string) $result->detail),
            default => throw ApiProblem::notFound(),
        };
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
