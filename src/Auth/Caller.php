<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Auth;

use LogicException;
use Symfony\Component\HttpFoundation\Request;

/**
 * The authenticated client of one request. It is an attribute of the request object, never a property of
 * a service: a worker serves many clients.
 */
final readonly class Caller
{
    private const string ATTRIBUTE = '_oxid_nova_caller';

    /**
     * @param string|null $tokenId null for the token request, which has a certificate and no token
     */
    public function __construct(public string $clientId, public ?string $tokenId)
    {
    }

    public function attachTo(Request $request): void
    {
        $request->attributes->set(self::ATTRIBUTE, $this);
    }

    public static function find(Request $request): ?self
    {
        $caller = $request->attributes->get(self::ATTRIBUTE);

        return $caller instanceof self ? $caller : null;
    }

    public static function ofRequest(Request $request): self
    {
        return self::find($request) ?? throw new LogicException('The operation has no authenticated caller.');
    }
}
