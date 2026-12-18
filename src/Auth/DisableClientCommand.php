<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Auth;

use OxidNova\Kernel\Audit\OperatorRecord;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The operator disables an API client (architecture document, section 16.3.3 rule 5): the client gets no
 * token, and the platform refuses its tokens with the next request on each node.
 */
#[AsCommand(self::NAME, 'Disables an API client: it gets no token, and its tokens are not valid.')]
final readonly class DisableClientCommand
{
    private const string NAME = 'client:disable';

    public function __construct(private ClientRegistry $clients, private OperatorRecord $record)
    {
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument('ID of the client.')]
        string $clientId,
    ): int {
        $this->record->change(self::NAME, $clientId, fn () => $this->clients->disable($clientId));
        $output->writeln(sprintf('Client "%s" is disabled.', $clientId));

        return Command::SUCCESS;
    }
}
