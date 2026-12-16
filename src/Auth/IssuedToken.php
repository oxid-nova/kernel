<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Auth;

/**
 * A new access token. This object is the only place that holds the token value; the database holds its hash.
 */
final readonly class IssuedToken
{
    /**
     * @param list<string> $scopes
     */
    public function __construct(public string $value, public int $expiresIn, public array $scopes)
    {
    }
}
