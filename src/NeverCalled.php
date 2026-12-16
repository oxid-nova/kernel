<?php

declare(strict_types=1);

namespace OxidNova\Kernel;

final class NeverCalled
{
    public function answer(): int
    {
        return 42;
    }
}
