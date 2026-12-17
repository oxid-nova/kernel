<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Event;

use OxidNova\KernelContracts\EventRecorder;

/**
 * The outbox of the platform (architecture document, section 17.2; hard rule A.6-5): each event is saved
 * in the database of the runtime, in the transaction of its state change. Nothing publishes to the broker
 * inside a request.
 */
final readonly class Outbox implements EventRecorder
{
    /**
     * @param string $source the identifier of the installation (PLATFORM_INSTANCE_ID)
     */
    public function __construct(private Queue $queue, private string $source)
    {
    }

    public function record(string $type, int $version, array $payload): void
    {
        $this->queue->add(RecordedEvent::now($type, $version, $payload, $this->source));
    }
}
