<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Api;

use OxidNova\Kernel\Problem\ApiProblem;

/**
 * The controller of each operation of the contract that this version of the platform does not implement.
 * The operation has a route, so that authentication and scopes protect it as the contract says.
 */
final class NotImplementedController
{
    public function __invoke(): never
    {
        throw ApiProblem::notImplemented();
    }
}
