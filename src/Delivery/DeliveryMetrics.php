<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

/**
 * The delivery metrics of the health endpoint (object "delivery" of the public contract).
 */
final readonly class DeliveryMetrics
{
    /**
     * @param int $lagSeconds the age of the oldest event that waits for an enabled plugin; 0 without such an event
     * @param int $deadEvents the number of events that the platform does not send again
     */
    public function __construct(private int $lagSeconds, private int $deadEvents)
    {
    }

    /**
     * @return array{lag_seconds: int, dead_events: int}
     */
    public function toContract(): array
    {
        return ['lag_seconds' => $this->lagSeconds, 'dead_events' => $this->deadEvents];
    }
}
