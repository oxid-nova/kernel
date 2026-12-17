<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Event;

use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * The relay worker of the RabbitMQ transport: a CLI process from the runtime image, with this command as
 * the start command (architecture document, section 8.3.4 rule 1). It runs until the container stops:
 * on the stop signal the current batch ends, then the command ends.
 */
#[AsCommand('outbox:relay', 'Publishes the events of the outbox table to RabbitMQ, until the process is stopped.')]
final class RelayCommand
{
    /** Microseconds between two looks at an empty outbox table: the database transport rule "1 second or less". */
    private const int PAUSE = 500_000;

    /** The state of this process, not data of a request: the container sent the stop signal. */
    private bool $stopped = false;

    public function __construct(
        private readonly SelectedTransport $selected,
        private readonly OutboxRelay $relay,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        if ($this->selected->transport() !== Transport::Amqp) {
            $output->writeln('With the database transport the Messenger table is the outbox: there is no relay.');

            return Command::FAILURE;
        }
        $this->stopOnSignal();
        while (!$this->stopped) {
            if ($this->relayBatch() === 0) {
                usleep(self::PAUSE);
            }
        }

        return Command::SUCCESS;
    }

    private function stopOnSignal(): void
    {
        $stop = function (): void {
            $this->stopped = true;
        };
        pcntl_async_signals(true);
        pcntl_signal(SIGTERM, $stop);
        pcntl_signal(SIGINT, $stop);
    }

    /**
     * The process boundary: a failure of the broker or of the database does not end the worker. The rows
     * of the failed batch stay unsent, and the worker tries again after the pause.
     */
    private function relayBatch(): int
    {
        try {
            return $this->relay->relayBatch();
        } catch (Throwable $failure) {
            // The text of a failure can hold a DSN, so only the class is written.
            $this->logger->error('Outbox relay: the batch failed ({class}).', ['class' => $failure::class]);
            $this->relay->reset();

            return 0;
        }
    }
}
