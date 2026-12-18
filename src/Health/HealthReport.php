<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Health;

use OxidNova\Kernel\Delivery\DeliveryMetrics;
use OxidNova\Kernel\Event\QueueMetrics;

/**
 * The result of one health check: the status, and the metrics of a runtime that can read them.
 */
final readonly class HealthReport
{
    private function __construct(
        public HealthStatus $status,
        public ?QueueMetrics $queue,
        public ?DeliveryMetrics $delivery,
    ) {
    }

    public static function healthy(QueueMetrics $queue, DeliveryMetrics $delivery): self
    {
        return new self(HealthStatus::Healthy, $queue, $delivery);
    }

    public static function unhealthy(): self
    {
        return new self(HealthStatus::Unhealthy, null, null);
    }
}
