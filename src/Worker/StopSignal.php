<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Worker;

/**
 * The stop signal of the container for a worker command (architecture document, section 16.4.2 rule 7):
 * the worker completes its current work and then ends. The object is the state of a worker process.
 */
final class StopSignal
{
    private bool $received = false;

    public function listen(): void
    {
        $stop = function (): void {
            $this->received = true;
        };
        pcntl_async_signals(true);
        pcntl_signal(SIGTERM, $stop);
        pcntl_signal(SIGINT, $stop);
    }

    public function isReceived(): bool
    {
        return $this->received;
    }
}
