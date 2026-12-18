<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Auth;

use OxidNova\Kernel\Audit\OperatorRecord;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The operator revokes all tokens of an API client (architecture document, section 16.3.3 rule 7). The
 * client stays active and can get a new token.
 */
#[AsCommand(self::NAME, 'Revokes all access tokens of an API client.')]
final readonly class RevokeTokensCommand
{
    private const string NAME = 'client:revoke-tokens';

    public function __construct(private ClientRegistry $clients, private OperatorRecord $record)
    {
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument('ID of the client.')]
        string $clientId,
    ): int {
        $tokens = $this->record->change(self::NAME, $clientId, fn (): int => $this->clients->revokeTokens($clientId));
        $output->writeln(sprintf('%d tokens of client "%s" are revoked.', $tokens, $clientId));

        return Command::SUCCESS;
    }
}
