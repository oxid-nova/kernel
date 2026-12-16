<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Module;

use RuntimeException;

/**
 * A domain module that the runtime names cannot be loaded. The runtime does not start without it.
 */
final class ModuleNotLoadable extends RuntimeException
{
    public static function because(string $package, string $reason): self
    {
        return new self(sprintf('The domain module "%s" cannot be loaded: %s', $package, $reason));
    }

    /**
     * @param list<string> $versions
     */
    public static function differentVersions(array $versions): self
    {
        return new self(sprintf(
            'The domain modules have different versions (%s). One runtime image holds one domain version.',
            implode(', ', $versions),
        ));
    }
}
