<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Database\ConnectionFactory;
use OxidNova\Kernel\Database\ConnectionKeeper;
use OxidNova\Kernel\Database\ServerCheck;
use OxidNova\Kernel\Health\HealthCheck;
use OxidNova\Kernel\Health\HealthController;
use OxidNova\Kernel\Migration\MigrateCommand;
use OxidNova\Kernel\Migration\Migrator;
use OxidNova\Kernel\Problem\ProblemDetailsListener;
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

    $services = $container->services()->defaults()->autowire()->autoconfigure();

    $services->set(ConnectionFactory::class);
    $services->set(ServerCheck::class)->arg('$dsn', '%env(DATABASE_URL)%');
    $services->set(Connection::class)
        ->factory([service(ConnectionFactory::class), 'create'])
        ->args(['%env(DATABASE_URL)%']);
    $services->set(ConnectionKeeper::class)->tag('kernel.event_listener', ['event' => 'kernel.request']);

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
