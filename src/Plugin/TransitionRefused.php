<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use DomainException;

/**
 * A change of a plugin state that the state diagram does not show.
 */
final class TransitionRefused extends DomainException
{
}
