<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Audit;

use InvalidArgumentException;

/**
 * A cursor that the platform did not give.
 */
final class InvalidCursor extends InvalidArgumentException
{
}
