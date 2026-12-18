<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Auth;

use OxidNova\Kernel\Audit\OperatorRecord;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The operator replaces the certificate of an API client (architecture document, section 16.3.3 rule 5).
 * The old certificate is not accepted after the change, also not together with a token that is still valid.
 */
#[AsCommand(self::NAME, 'Replaces the certificate of an API client. Only the fingerprint is stored.')]
final readonly class ReplaceCertificateCommand
{
    private const string NAME = 'client:certificate';

    public function __construct(private ClientRegistry $clients, private OperatorRecord $record)
    {
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument('ID of the client.')]
        string $clientId,
        #[Argument('PEM file of the new client certificate.')]
        string $certificate,
    ): int {
        $fingerprint = ClientCertificate::fingerprintOfFile($certificate)
            ?? throw new ClientNotCreated('The file holds no certificate.');
        $replace = fn () => $this->clients->replaceCertificate($clientId, $fingerprint);
        $this->record->change(self::NAME, $clientId, $replace);
        $output->writeln(sprintf('Client "%s" has the new certificate.', $clientId));

        return Command::SUCCESS;
    }
}
