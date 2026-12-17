<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Auth;

use OxidNova\PlatformContracts\Api\MerchantApi;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The operator creates an API client in the runtime container. It is the only way to create a client, and
 * so the way to create the first one.
 */
#[AsCommand('client:create', 'Creates an API client for a client certificate.')]
final readonly class CreateClientCommand
{
    private const string CLIENT_ID = '/^[a-z0-9][a-z0-9._-]{0,63}$/';

    public function __construct(private MerchantApi $api, private ClientRegistry $clients)
    {
    }

    /**
     * @param list<string> $scope
     */
    public function __invoke(
        OutputInterface $output,
        #[Argument('ID of the new client: lower-case letters, digits, ".", "_" and "-".')]
        string $clientId,
        #[Argument('PEM file of the client certificate. Only its fingerprint is stored.')]
        string $certificate,
        #[Option('A scope that tokens of the client may hold. Repeat the option for each scope.')]
        array $scope = [],
    ): int {
        if (preg_match(self::CLIENT_ID, $clientId) !== 1) {
            throw new ClientNotCreated('The client ID is not valid.');
        }
        $unknown = array_diff($scope, $this->api->scopes());
        if ($unknown !== []) {
            throw new ClientNotCreated('The contract has no scope ' . implode(', ', $unknown) . '.');
        }
        $fingerprint = ClientCertificate::fingerprintOfFile($certificate)
            ?? throw new ClientNotCreated('The file holds no certificate.');
        $this->clients->create($clientId, $fingerprint, array_values($scope));
        $output->writeln(sprintf('Client "%s" is created.', $clientId));

        return Command::SUCCESS;
    }
}
