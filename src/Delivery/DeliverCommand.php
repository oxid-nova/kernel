<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Event\Bus;
use OxidNova\Kernel\Maintenance\Retention;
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

    /** Microseconds of pause after a failed part, so that a lasting fault does not fill the log. */
    private const int PAUSE_AFTER_FAILURE = 1_000_000;

    /** Seconds between two cleanups that found nothing. */
    private const int CLEANUP_INTERVAL = 60;

    /** The state of this process, not data of a request: the time of the next cleanup. */
    private int $nextCleanup = 0;

    public function __construct(
        private readonly FanOut $fanOut,
        private readonly Dispatcher $dispatcher,
        private readonly Cleanup $cleanup,
        private readonly Retention $retention,
        private readonly Connection $connection,
        private readonly StopSignal $stop,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(): int
    {
        $this->stop->listen();
        while (!$this->stop->isReceived()) {
            if ($this->step() === 0) {
                usleep(self::PAUSE);
            }
        }
        $this->guarded($this->drain(...));

        return Command::SUCCESS;
    }

    /**
     * The three parts fail alone: a broker that does not answer stops the reading of the bus, and the
     * events that wait in the delivery table are sent.
     */
    private function step(): int
    {
        return $this->guarded($this->fanOut->run(...))
            + $this->guarded($this->dispatcher->tick(...))
            + $this->guarded($this->cleanUpWhenDue(...));
    }

    private function drain(): int
    {
        $this->dispatcher->drain();

        return 0;
    }

    private function cleanUpWhenDue(): int
    {
        if (time() < $this->nextCleanup) {
            return 0;
        }
        $removed = $this->cleanup->run() + $this->retention->run();
        // After a cleanup that removed rows, the next step looks again: a batch can be full.
        $this->nextCleanup = $removed > 0 ? 0 : time() + self::CLEANUP_INTERVAL;

        return $removed;
    }

    /**
     * The process boundary: a failure of the database, of the broker or of the code does not end the
     * worker. The events of the failed part stay where they were, and the worker tries again after a pause.
     * The database connection is closed: the next statement opens a new one. A request that is in flight
     * stays in flight; its result is saved with the new connection, or the event is sent again after the lease.
     *
     * @param callable(): int $work
     */
    private function guarded(callable $work): int
    {
        try {
            return $work();
        } catch (Throwable $failure) {
            // The text of a failure can hold a DSN, so only the class is written.
            $this->logger->error('Delivery worker: a step failed ({class}).', ['class' => $failure::class]);
            $this->connection->close();
            usleep(self::PAUSE_AFTER_FAILURE);

            return 0;
        }
    }
}
