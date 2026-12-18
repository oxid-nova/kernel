<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The operator reads the dead events in the runtime container.
 */
#[AsCommand('events:dead', 'Lists the events that no merchant application accepted after the last retry.')]
final readonly class DeadEventsCommand
{
    public function __construct(private DeadLetters $letters)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $letters = $this->letters->all();
        if ($letters === []) {
            $output->writeln('No event is dead.');

            return Command::SUCCESS;
        }
        (new Table($output))
            ->setHeaders(['Delivery', 'Plugin', 'Event ID', 'Attempts', 'Last attempt (UTC)'])
            ->setRows($letters)
            ->render();
        $output->writeln('Send one again with: vendor/bin/kernel events:retry <delivery>');

        return Command::SUCCESS;
    }
}
