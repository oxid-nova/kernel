<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The operator gets the signing key of a plugin in the runtime container, and gives it to the merchant
 * application (owner decision 2026-12-18). The database holds the key only in encrypted form, so the
 * command makes a new key each time: the key is shown one time, and the key before it is not valid any more.
 */
#[AsCommand('plugin:signing-key', 'Makes a new signing key for a plugin and shows it one time.')]
final readonly class SigningKeyCommand
{
    public function __construct(private PluginRegistry $plugins)
    {
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument('Name of the plugin, as it is registered.')]
        string $plugin,
    ): int {
        $key = $this->plugins->renewSigningKey($plugin);
        if ($key === null) {
            $output->writeln(sprintf('No plugin has the name "%s".', $plugin));

            return Command::FAILURE;
        }
        // Only the key is on the first line, so that a script can read it.
        $output->writeln($key);
        $output->writeln('This text is the HMAC-SHA256 key for the header X-Platform-Signature.');
        $output->writeln('It is not shown again.');

        return Command::SUCCESS;
    }
}
