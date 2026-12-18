<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use JsonException;
use OxidNova\Kernel\Api\IdempotentCall;
use OxidNova\Kernel\Api\StoredResponse;
use OxidNova\Kernel\Auth\Caller;
use OxidNova\Kernel\Problem\ApiProblem;
use OxidNova\PlatformContracts\Api\MerchantApi;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /v1/plugins of the public contract (operation "registerPlugin"). The plugin, its event and the
 * result for the idempotency key are written in the transaction of the request: a refused request writes
 * nothing.
 */
final readonly class RegisterPluginController
{
    private const string OPERATION = 'registerPlugin';

    public function __construct(
        private MerchantApi $api,
        private PluginLifecycle $lifecycle,
        private RegistrationRules $rules,
        private IdempotentCall $calls,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $body = $request->getContent();

        return $this->calls->run($request, self::OPERATION, $body, function () use ($request, $body): StoredResponse {
            $plugin = $this->pluginOf($body);
            $request->attributes->set(Plugin::REQUEST_ATTRIBUTE, $plugin->id);
            $this->lifecycle->install($plugin, Caller::ofRequest($request)->clientId);

            return StoredResponse::json(201, $plugin->toContract());
        });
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
        $refusals = $this->rules->refusals($data);
        if ($refusals !== []) {
            throw ApiProblem::invalid($refusals);
        }

        return Plugin::installed($data);
    }
}
