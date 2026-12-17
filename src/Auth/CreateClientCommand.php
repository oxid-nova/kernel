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

    private const int PLUGIN_NAME_LENGTH = 190;

    private const string REGISTRY_WRITE = 'plugins:write';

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
        #[Option('Name of the plugin of which this client is the merchant module. Its tokens are valid only'
            . ' while the plugin is enabled; uninstall removes the client.')]
        ?string $plugin = null,
    ): int {
        $this->check($clientId, $scope, $plugin);
        $fingerprint = ClientCertificate::fingerprintOfFile($certificate)
            ?? throw new ClientNotCreated('The file holds no certificate.');
        $this->clients->create($clientId, $fingerprint, array_values($scope), $plugin);
        $output->writeln(sprintf('Client "%s" is created.', $clientId));

        return Command::SUCCESS;
    }

    /**
     * @param array<array-key, string> $scopes
     */
    private function check(string $clientId, array $scopes, ?string $plugin): void
    {
        if (preg_match(self::CLIENT_ID, $clientId) !== 1) {
            throw new ClientNotCreated('The client ID is not valid.');
        }
        $unknown = array_diff($scopes, $this->api->scopes());
        if ($unknown !== []) {
            throw new ClientNotCreated('The contract has no scope ' . implode(', ', $unknown) . '.');
        }
        if ($plugin === null) {
            return;
        }
        if ($plugin === '' || strlen($plugin) > self::PLUGIN_NAME_LENGTH) {
            throw new ClientNotCreated('The plugin name is not valid.');
        }
        // A module must not change the registry that decides if the module is active.
        if (in_array(self::REGISTRY_WRITE, $scopes, true)) {
            throw new ClientNotCreated('The client of a plugin cannot hold the scope ' . self::REGISTRY_WRITE . '.');
        }
    }
}
