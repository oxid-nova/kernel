<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Event\Bus;
use OxidNova\Kernel\Worker\StopSignal;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Throwable;

/**
 * The delivery worker: a CLI process from the runtime image, with this command as the start command. It
 * reads the event bus on each transport, queues each event for the plugins that subscribed to it, sends
 * the queued events to the merchant applications and removes old rows. It runs until the container stops:
 * on the stop signal it waits for the requests in flight, then the command ends.
 */
#[AsCommand('events:deliver', 'Delivers the events to the subscribed plugins, until the process is stopped.')]
final class DeliverCommand
{
    /** Microseconds between two looks when there was no work: the database transport rule "1 second or less". */
    private const int PAUSE = 250_000;

    /** Seconds between two cleanups that found nothing. */
    private const int CLEANUP_INTERVAL = 60;

    /** The state of this process, not data of a request: the time of the next cleanup. */
    private int $nextCleanup = 0;

    public function __construct(
        private readonly Bus $bus,
        private readonly DeliveryQueue $queue,
        private readonly Dispatcher $dispatcher,
        private readonly Cleanup $cleanup,
        private readonly Connection $connection,
        private readonly StopSignal $stop,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(): int
    {
        $this->stop->listen();
        while (!$this->stop->isReceived()) {
            if ($this->guarded($this->step(...)) === 0) {
                usleep(self::PAUSE);
            }
        }
        $this->guarded(function (): int {
            $this->dispatcher->drain();

            return 0;
        });

        return Command::SUCCESS;
    }

    private function step(): int
    {
        return $this->bus->consume($this->queue->add(...)) + $this->dispatcher->tick() + $this->cleanUpWhenDue();
    }

    private function cleanUpWhenDue(): int
    {
        if (time() < $this->nextCleanup) {
            return 0;
        }
        $removed = $this->cleanup->run();
        // After a cleanup that removed rows, the next step looks again: a batch can be full.
        $this->nextCleanup = $removed > 0 ? 0 : time() + self::CLEANUP_INTERVAL;

        return $removed;
    }

    /**
     * The process boundary: a failure of the database, of the broker or of the code does not end the
     * worker. The events of the failed step stay where they were, and the worker tries again after the pause.
     *
     * @param callable(): int $work
     */
    private function guarded(callable $work): int
    {
        try {
            return $work();
        } catch (Throwable $failure) {
            // The text of a failure can hold a DSN, so only the class is written.
            $this->logger->error('Delivery worker: the step failed ({class}).', ['class' => $failure::class]);
            $this->dispatcher->abandon();
            $this->connection->close();

            return 0;
        }
    }
}
