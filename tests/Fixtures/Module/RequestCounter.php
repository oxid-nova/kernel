<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Fixtures\Module;

use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Contracts\Service\ResetInterface;

/**
 * A stateful service: it counts what it saw and writes the count into a response header. The state is kept
 * in a property and reset through ResetInterface, as rule 2 of the worker mode demands.
 */
final class RequestCounter implements ResetInterface
{
    private int $seen = 0;

    public function __invoke(ResponseEvent $event): void
    {
        $event->getResponse()->headers->set('X-Fixture-Seen', (string) ++$this->seen);
    }

    public function reset(): void
    {
        $this->seen = 0;
    }
}
