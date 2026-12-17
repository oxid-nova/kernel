<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Api\IdempotencyKeys;
use OxidNova\Kernel\Api\NotImplementedController;
use OxidNova\Kernel\Api\OperationCatalog;
use OxidNova\Kernel\Audit\AuditLog;
use OxidNova\Kernel\Auth\Authenticator;
use OxidNova\Kernel\Auth\ClientRegistry;
use OxidNova\Kernel\Auth\CreateClientCommand;
use OxidNova\Kernel\Auth\TokenController;
use OxidNova\Kernel\Auth\TokenStore;
use OxidNova\Kernel\Database\ConnectionFactory;
use OxidNova\Kernel\Database\ConnectionKeeper;
use OxidNova\Kernel\Database\ServerCheck;
use OxidNova\Kernel\Health\HealthCheck;
use OxidNova\Kernel\Health\HealthController;
use OxidNova\Kernel\Migration\MigrateCommand;
use OxidNova\Kernel\Migration\Migrator;
use OxidNova\Kernel\Plugin\DisablePluginController;
use OxidNova\Kernel\Plugin\EnablePluginController;
use OxidNova\Kernel\Plugin\GetPluginController;
use OxidNova\Kernel\Plugin\ListPluginsController;
use OxidNova\Kernel\Plugin\PluginLifecycle;
use OxidNova\Kernel\Plugin\PluginRegistry;
use OxidNova\Kernel\Plugin\RegisterPluginController;
use OxidNova\Kernel\Plugin\UninstallGuard;
use OxidNova\Kernel\Plugin\UninstallPluginController;
use OxidNova\Kernel\Problem\ProblemDetailsListener;
use OxidNova\PlatformContracts\Api\MerchantApi;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

// The services of the kernel. A domain module adds its own services through its Module class.
return static function (ContainerConfigurator $container): void {
    $container->extension('framework', [
        'http_method_override' => false,
        'handle_all_throwables' => true,
        'php_errors' => ['log' => true],
        'router' => ['resource' => __DIR__ . '/routes.php', 'type' => 'php', 'utf8' => true],
    ]);

    // An access token expires after one hour. The value is provisional; the deployment can set the variable.
    $container->parameters()->set('env(PLATFORM_TOKEN_LIFETIME)', '3600');

    $services = $container->services()->defaults()->autowire()->autoconfigure();

    $services->set(ConnectionFactory::class);
    $services->set(ServerCheck::class)->arg('$dsn', '%env(DATABASE_URL)%');
    $services->set(Connection::class)
        ->factory([service(ConnectionFactory::class), 'create'])
        ->args(['%env(DATABASE_URL)%']);
    $services->set(ConnectionKeeper::class)->tag('kernel.event_listener', ['event' => 'kernel.request']);

    // The public contract: the reader of the OpenAPI file, and the compiled list of its operations.
    $services->set(MerchantApi::class)->factory([MerchantApi::class, 'version1']);
    $services->set(OperationCatalog::class)->arg('$operations', '%oxid_nova.operations%');
    $services->set(NotImplementedController::class)->public();
    $services->set(IdempotencyKeys::class);

    // Authentication runs after the router and after the connection check, and before each controller.
    $services->set(ClientRegistry::class);
    $services->set(TokenStore::class)->arg('$lifetime', '%env(int:PLATFORM_TOKEN_LIFETIME)%');
    $services->set(Authenticator::class)
        ->tag('kernel.event_listener', ['event' => 'kernel.request', 'priority' => -16]);
    $services->set(TokenController::class)->public();
    $services->set(CreateClientCommand::class);

    $services->set(PluginRegistry::class);
    $services->set(RegisterPluginController::class)->public();
    $services->set(ListPluginsController::class)->public();
    $services->set(GetPluginController::class)->public();
    $services->set(UninstallGuard::class);
    $services->set(PluginLifecycle::class);
    $services->set(EnablePluginController::class)->public();
    $services->set(DisablePluginController::class)->public();
    $services->set(UninstallPluginController::class)->public();

    $services->set(AuditLog::class)->tag('kernel.event_listener', ['event' => 'kernel.response']);

    $services->set(Migrator::class)->arg('$migrationPaths', '%oxid_nova.migration_paths%');
    $services->set(MigrateCommand::class);

    $services->set(HealthCheck::class);
    $services->set(HealthController::class)
        ->arg('$kernelVersion', '%oxid_nova.kernel_version%')
        ->arg('$domainVersion', '%oxid_nova.domain_version%')
        ->tag('controller.service_arguments');

    // Before the error listener of the framework, which writes the text of the failure to the log.
    $services->set(ProblemDetailsListener::class)
        ->tag('kernel.event_listener', ['event' => 'kernel.exception', 'priority' => 64]);
};
