<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The operator sends a dead event again, after the merchant application is repaired.
 */
#[AsCommand('events:retry', 'Sends a dead event again, as the next event of its plugin.')]
final readonly class RetryEventCommand
{
    public function __construct(private DeadLetters $letters)
    {
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument('The number in the column "Delivery" of the command events:dead.')]
        int $delivery,
    ): int {
        if (!$this->letters->sendAgain($delivery)) {
            $output->writeln(sprintf('No dead event has the delivery number %d.', $delivery));

            return Command::FAILURE;
        }
        $output->writeln(sprintf('Delivery %d waits again. The delivery worker sends it.', $delivery));

        return Command::SUCCESS;
    }
}
