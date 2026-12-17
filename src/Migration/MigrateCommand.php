<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Migration;

use OxidNova\Kernel\Configuration\RuntimeConfiguration;
use OxidNova\Kernel\Database\ServerCheck;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The first step of each container start. A failure ends the command with an error, so that the
 * container start stops before the web server or a worker runs.
 */
#[AsCommand('kernel:migrate', 'Checks the configuration and the database server and applies the migrations.')]
final readonly class MigrateCommand
{
    public function __construct(
        private RuntimeConfiguration $configuration,
        private ServerCheck $server,
        private MigrationLock $lock,
        private Migrator $migrator,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        $this->configuration->assertValid();
        $this->server->assertSupported();
        $applied = $this->lock->hold($this->migrator->migrate(...));
        $output->writeln(sprintf('%d %s applied.', $applied, $applied === 1 ? 'migration' : 'migrations'));

        return Command::SUCCESS;
    }
}
