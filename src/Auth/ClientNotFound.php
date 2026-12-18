<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Auth;

use RuntimeException;

final class ClientNotFound extends RuntimeException
{
    public static function withId(string $id): self
    {
        return new self('No client has the ID "' . $id . '".');
    }
}
