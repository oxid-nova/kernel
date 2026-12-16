<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Auth;

use OxidNova\Kernel\Api\OperationCatalog;
use OxidNova\Kernel\Database\UtcTime;
use OxidNova\Kernel\Problem\ApiProblem;
use OxidNova\PlatformContracts\Api\Operation;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Checks before each controller what the contract demands for the operation: the client certificate, the
 * access token and the scopes. There is no path around it: an operation without a requirement is one that
 * the contract declares with an empty "security" list.
 */
final readonly class Authenticator
{
    public function __construct(private OperationCatalog $operations, private TokenStore $tokens)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $route = $request->attributes->get('_route');
        $operation = $this->operations->find(is_string($route) ? $route : null);
        if ($operation === null || !$event->isMainRequest()) {
            return;
        }
        $fingerprint = ClientCertificate::fingerprintOf($request);
        if ($operation->needsClientCertificate && $fingerprint === null) {
            throw ApiProblem::unauthorized();
        }
        if ($operation->needsToken) {
            $this->checkToken($request, $fingerprint, $operation);
        }
    }

    /**
     * The caller is known as soon as its token is valid, also when the token does not hold the scope: the
     * audit log names the client of a forbidden call.
     */
    private function checkToken(Request $request, ?string $fingerprint, Operation $operation): void
    {
        $token = $this->tokens->find(self::bearerToken($request));
        if ($token === null || !$token->isValidFor($fingerprint, UtcTime::now())) {
            throw ApiProblem::unauthorized();
        }
        (new Caller($token->clientId, $token->id))->attachTo($request);
        if (!$token->holds($operation->scopes)) {
            throw ApiProblem::forbidden();
        }
    }

    private static function bearerToken(Request $request): string
    {
        $header = (string) $request->headers->get('Authorization');
        if (!str_starts_with($header, 'Bearer ') || strlen($header) > 512) {
            throw ApiProblem::unauthorized();
        }

        return substr($header, 7);
    }
}
