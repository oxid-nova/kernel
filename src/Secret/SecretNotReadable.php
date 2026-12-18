<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Secret;

use RuntimeException;

/**
 * A secret in the database was not encrypted with the secret key of this installation, or its text is
 * damaged. The text names the variable and never a value.
 */
final class SecretNotReadable extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('A secret in the database cannot be read with PLATFORM_SECRET_KEY.');
    }
}
