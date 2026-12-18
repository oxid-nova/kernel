<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Event;

use Closure;

/**
 * The event bus as a worker reads it. The transport DSN of the deployment selects the implementation.
 */
interface Bus
{
    /**
     * Gives the next events to the handler, oldest first, and marks them as processed. The handler writes
     * to the database of the runtime in one transaction: when it fails, no event of the call is processed,
     * and the bus gives the events again. An event can arrive two times.
     *
     * @param Closure(RecordedEvent): void $handler
     *
     * @return int the number of events that this call processed; 0 when no event waits
     */
    public function consume(Closure $handler): int;
}
