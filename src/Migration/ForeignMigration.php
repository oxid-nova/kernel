<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Migration;

use OxidNova\KernelContracts\Migration;
use RuntimeException;

/**
 * A migration class does not extend the base class of the kernel contracts. The runtime does not start.
 */
final class ForeignMigration extends RuntimeException
{
    public static function ofClass(string $class): self
    {
        return new self(sprintf('The migration "%s" does not extend %s.', $class, Migration::class));
    }
}
