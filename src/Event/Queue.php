<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Event;

/**
 * The place in the database of the runtime where an event waits for the event bus.
 */
interface Queue
{
    /**
     * Saves the event on the database connection of the runtime: inside the transaction of the caller.
     */
    public function add(RecordedEvent $event): void;

    /**
     * The values of the switch rule (architecture document, section 17.1). One database statement.
     */
    public function metrics(): QueueMetrics;
}
