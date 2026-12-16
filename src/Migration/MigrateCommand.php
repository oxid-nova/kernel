<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Migration;

use OxidNova\Kernel\Database\ServerCheck;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The first step of each container start. A failure ends the command with an error, so that the
 * container start stops before the web server or a worker runs.
 */
#[AsCommand('kernel:migrate', 'Checks the database server and applies the migrations of the runtime.')]
final readonly class MigrateCommand
{
    public function __construct(private ServerCheck $server, private Migrator $migrator)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $this->server->assertSupported();
        $applied = $this->migrator->migrate();
        $output->writeln(sprintf('%d %s applied.', $applied, $applied === 1 ? 'migration' : 'migrations'));

        return Command::SUCCESS;
    }
}
