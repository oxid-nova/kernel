<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Auth;

final readonly class Client
{
    /**
     * @param list<string> $scopes the scopes that a token of the client may hold
     */
    public function __construct(public string $id, public array $scopes)
    {
    }
}
