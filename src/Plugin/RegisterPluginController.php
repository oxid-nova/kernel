<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use Doctrine\DBAL\Connection;
use JsonException;
use OxidNova\Kernel\Api\IdempotencyKeys;
use OxidNova\Kernel\Api\StoredResponse;
use OxidNova\Kernel\Auth\Caller;
use OxidNova\Kernel\Problem\ApiProblem;
use OxidNova\PlatformContracts\Api\MerchantApi;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * POST /v1/plugins of the public contract (operation "registerPlugin"). The plugin and the result for the
 * idempotency key are written in one transaction: a refused request writes nothing.
 */
final readonly class RegisterPluginController
{
    private const string OPERATION = 'registerPlugin';

    public function __construct(
        private MerchantApi $api,
        private PluginRegistry $plugins,
        private IdempotencyKeys $keys,
        private Connection $connection,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $clientId = Caller::ofRequest($request)->clientId;
        $key = IdempotencyKeys::keyOf($request);
        $body = $request->getContent();
        $first = $key === null ? null : $this->keys->firstResult($clientId, self::OPERATION, $key, $body);
        if ($first !== null) {
            return $first->toResponse();
        }
        $plugin = $this->pluginOf($body);
        $request->attributes->set(Plugin::REQUEST_ATTRIBUTE, $plugin->id);
        $result = $this->connection->transactional(function () use ($clientId, $key, $body, $plugin): StoredResponse {
            $this->plugins->register($clientId, $plugin);
            $result = new StoredResponse(201, json_encode($plugin->toContract(), JSON_THROW_ON_ERROR));
            if ($key !== null) {
                $this->keys->remember($clientId, self::OPERATION, $key, $body, $result);
            }

            return $result;
        });

        return $result->toResponse();
    }

    private function pluginOf(string $body): Plugin
    {
        try {
            // Decoded with objects for the check: as an array, an empty JSON object is the same as an empty list.
            $document = json_decode($body, false, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ApiProblem::unprocessable('The request body is not JSON.');
        }
        $errors = $this->api->requestErrors(self::OPERATION, 'application/json', $document);
        $data = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        if ($errors !== [] || !is_array($data)) {
            throw ApiProblem::invalid($errors);
        }

        return Plugin::installed($data);
    }
}
