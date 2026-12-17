<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Auth;

use OxidNova\Kernel\Problem\ApiProblem;
use OxidNova\PlatformContracts\Api\MerchantApi;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * POST /v1/oauth/token of the public contract (operation "createToken"). The request has no secret: the
 * client certificate identifies the client, and "client_id" must name the client that owns the certificate.
 */
final readonly class TokenController
{
    public function __construct(private MerchantApi $api, private ClientRegistry $clients, private TokenStore $tokens)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $form = $request->request->all();
        if ($this->api->requestErrors('createToken', 'application/x-www-form-urlencoded', $form) !== []) {
            throw ApiProblem::badRequest('The request is not a client credentials request.');
        }
        $client = $this->clients->ownerOf((string) ClientCertificate::fingerprintOf($request));
        $clientId = (string) $request->request->get('client_id');
        if ($client === null || !$client->active || !hash_equals($client->id, $clientId)) {
            throw ApiProblem::unauthorized();
        }
        (new Caller($client->id, null))->attachTo($request);
        $token = $this->tokens->issue($client, Scopes::granted($form['scope'] ?? null, $client->scopes));

        return new JsonResponse([
            'access_token' => $token->value,
            'token_type' => 'Bearer',
            'expires_in' => $token->expiresIn,
            'scope' => implode(' ', $token->scopes),
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
