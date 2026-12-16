<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Fixtures\Module;

use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * The defect that the worker mode forbids: request data in a static property. Nothing can reset it.
 */
final class LeakyRequestCounter
{
    private static int $seen = 0;

    public function __invoke(ResponseEvent $event): void
    {
        $event->getResponse()->headers->set('X-Fixture-Seen', (string) ++self::$seen);
    }
}
