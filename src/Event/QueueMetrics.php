<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Event;

/**
 * The queue metrics of the health endpoint (architecture document, section 17.1, "Monitoring").
 */
final readonly class QueueMetrics
{
    /**
     * @param int $lagSeconds the age of the oldest event that did not leave the database; 0 without such an event
     * @param int $ratePerMinute the number of events that were recorded in the last 60 seconds
     */
    public function __construct(private Transport $transport, private int $lagSeconds, private int $ratePerMinute)
    {
    }

    /**
     * @return array{transport: string, lag_seconds: int, rate_per_minute: int} the object "queue" of the contract
     */
    public function toContract(): array
    {
        return [
            'transport' => $this->transport->value,
            'lag_seconds' => $this->lagSeconds,
            'rate_per_minute' => $this->ratePerMinute,
        ];
    }
}
