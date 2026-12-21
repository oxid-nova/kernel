<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Api\CheckedParameters;
use OxidNova\Kernel\Api\IdempotencyKeys;
use OxidNova\Kernel\Api\IdempotentCall;
use OxidNova\Kernel\Api\ModuleOperationController;
use OxidNova\Kernel\Api\OperationCatalog;
use OxidNova\Kernel\Audit\AuditEntries;
use OxidNova\Kernel\Audit\AuditLog;
use OxidNova\Kernel\Audit\ExportAuditLogCommand;
use OxidNova\Kernel\Audit\ExportAuditLogController;
use OxidNova\Kernel\Audit\OperatorRecord;
use OxidNova\Kernel\Auth\Authenticator;
use OxidNova\Kernel\Auth\ClientRegistry;
use OxidNova\Kernel\Auth\CreateClientCommand;
use OxidNova\Kernel\Auth\DisableClientCommand;
use OxidNova\Kernel\Auth\ReplaceCertificateCommand;
use OxidNova\Kernel\Auth\RevokeTokensCommand;
use OxidNova\Kernel\Auth\TokenController;
use OxidNova\Kernel\Auth\TokenStore;
use OxidNova\Kernel\Database\ConnectionFactory;
use OxidNova\Kernel\Configuration\RuntimeConfiguration;
use OxidNova\Kernel\Database\ConnectionKeeper;
use OxidNova\Kernel\Database\RequestTransaction;
use OxidNova\Kernel\Database\ServerCheck;
use OxidNova\Kernel\Delivery\Claims;
use OxidNova\Kernel\Database\OldRows;
use OxidNova\Kernel\Delivery\Cleanup;
use OxidNova\Kernel\Delivery\DeadEventsCommand;
use OxidNova\Kernel\Delivery\DeadLetters;
use OxidNova\Kernel\Delivery\DeliverCommand;
use OxidNova\Kernel\Delivery\DeliveryClientFactory;
use OxidNova\Kernel\Delivery\DeliveryGauge;
use OxidNova\Kernel\Delivery\DeliveryQueue;
use OxidNova\Kernel\Delivery\Dispatcher;
use OxidNova\Kernel\Delivery\FanOut;
use OxidNova\Kernel\Delivery\NextEvents;
use OxidNova\Kernel\Delivery\RetryEventCommand;
use OxidNova\Kernel\Delivery\Subscriptions;
use OxidNova\Kernel\Event\BrokerBus;
use OxidNova\Kernel\Event\BrokerFactory;
use OxidNova\Kernel\Event\Bus;
use OxidNova\Kernel\Event\EventSerializer;
use OxidNova\Kernel\Event\MessengerBus;
use OxidNova\Kernel\Event\MessengerTable;
use OxidNova\Kernel\Event\Outbox;
use OxidNova\Kernel\Event\OutboxRelay;
use OxidNova\Kernel\Event\OutboxTable;
use OxidNova\Kernel\Event\Queue;
use OxidNova\Kernel\Event\QueueGauge;
use OxidNova\Kernel\Event\RelayCommand;
use OxidNova\Kernel\Event\SelectedTransport;
use OxidNova\Kernel\Health\HealthCheck;
use OxidNova\Kernel\Health\HealthController;
use OxidNova\Kernel\Maintenance\Retention;
use OxidNova\Kernel\Migration\MigrateCommand;
use OxidNova\Kernel\Migration\MigrationLock;
use OxidNova\Kernel\Migration\Migrator;
use OxidNova\Kernel\Plugin\DisablePluginController;
use OxidNova\Kernel\Plugin\EnablePluginController;
use OxidNova\Kernel\Plugin\GetPluginController;
use OxidNova\Kernel\Plugin\ListPluginsController;
use OxidNova\Kernel\Plugin\PluginLifecycle;
use OxidNova\Kernel\Plugin\PluginRegistry;
use OxidNova\Kernel\Plugin\RegisterPluginController;
use OxidNova\Kernel\Plugin\RegistrationRules;
use OxidNova\Kernel\Plugin\SigningKeyCommand;
use OxidNova\Kernel\Plugin\LastHandlerGuard;
use OxidNova\Kernel\Plugin\UninstallPluginController;
use OxidNova\Kernel\Problem\ProblemDetailsListener;
use OxidNova\Kernel\Secret\SecretBox;
use OxidNova\Kernel\Worker\StopSignal;
use OxidNova\KernelContracts\EventRecorder;
use OxidNova\PlatformContracts\Api\MerchantApi;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Contracts\HttpClient\HttpClientInterface;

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
    // The database transport is the default transport of the architecture document (section 17.1).
    $container->parameters()->set('env(MESSENGER_TRANSPORT_DSN)', 'doctrine://default');

    $services = $container->services()->defaults()->autowire()->autoconfigure();

    $services->set(ConnectionFactory::class);
    $services->set(ServerCheck::class)->arg('$dsn', '%env(DATABASE_URL)%');
    $services->set(Connection::class)
        ->factory([service(ConnectionFactory::class), 'create'])
        ->args(['%env(DATABASE_URL)%']);
    $services->set(ConnectionKeeper::class)->tag('kernel.event_listener', ['event' => 'kernel.request']);
    // A request that can change state runs in one transaction. The audit log ends it.
    $services->set(RequestTransaction::class)
        ->tag('kernel.event_listener', ['event' => 'kernel.controller']);

    // The variables that the container start checks. A missing instance ID is null here, so that the check
    // can name the variable.
    $services->set(RuntimeConfiguration::class)
        ->arg('$instanceId', '%env(default::PLATFORM_INSTANCE_ID)%')
        ->arg('$secretKey', '%env(default::PLATFORM_SECRET_KEY)%');
    // Encrypts the secrets in the database, for example the signing keys of the plugins.
    $services->set(SecretBox::class)->arg('$key', '%env(PLATFORM_SECRET_KEY)%');
    $services->set(StopSignal::class)->share(false);

    // The event bus. The transport DSN selects the place where an event waits in the database.
    $services->set(EventSerializer::class);
    $services->set(QueueGauge::class)->arg('$dsn', '%env(DATABASE_URL)%');
    $services->set(MessengerTable::class);
    $services->set(OutboxTable::class)->arg('$dsn', '%env(DATABASE_URL)%');
    $services->set(SelectedTransport::class)->arg('$dsn', '%env(MESSENGER_TRANSPORT_DSN)%');
    $services->set(Queue::class)->factory([service(SelectedTransport::class), 'queue']);
    $services->set(Outbox::class)->arg('$source', '%env(PLATFORM_INSTANCE_ID)%');
    $services->alias(EventRecorder::class, Outbox::class);
    // The relay worker of the RabbitMQ transport.
    $services->set(BrokerFactory::class);
    $services->set(SenderInterface::class)
        ->factory([service(BrokerFactory::class), 'sender'])
        ->args(['%env(MESSENGER_TRANSPORT_DSN)%']);
    $services->set(OutboxRelay::class);
    $services->set(RelayCommand::class);
    // The bus as the delivery worker reads it.
    $services->set(MessengerBus::class)->arg('$dsn', '%env(DATABASE_URL)%');
    $services->set(BrokerBus::class)->arg('$dsn', '%env(MESSENGER_TRANSPORT_DSN)%');
    $services->set(Bus::class)->factory([service(SelectedTransport::class), 'bus']);

    // Delivery of the events to the merchant applications. The worker presents the certificate of the runtime.
    $services->set(Subscriptions::class);
    $services->set(DeliveryQueue::class);
    $services->set(NextEvents::class);
    $services->set(Claims::class);
    $services->set(DeliveryClientFactory::class);
    $services->set(HttpClientInterface::class)
        ->factory([service(DeliveryClientFactory::class), 'create'])
        ->args([
            '%env(default::PLATFORM_TLS_CERTIFICATE)%',
            '%env(default::PLATFORM_TLS_KEY)%',
            '%env(default::PLATFORM_TLS_CLIENT_CA)%',
            '%env(bool:default::PLATFORM_DEV_API_WITHOUT_MTLS)%',
        ]);
    $services->set(Dispatcher::class);
    $services->set(OldRows::class);
    $services->set(Retention::class);
    $services->set(Cleanup::class);
    $services->set(DeliveryGauge::class);
    $services->set(DeadLetters::class);
    $services->set(FanOut::class)->arg('$dsn', '%env(DATABASE_URL)%');
    $services->set(DeliverCommand::class);
    $services->set(DeadEventsCommand::class);
    $services->set(RetryEventCommand::class);

    // The public contract: the reader of the OpenAPI file, and the compiled list of its operations.
    $services->set(MerchantApi::class)->factory([MerchantApi::class, 'version1']);
    $services->set(OperationCatalog::class)->arg('$operations', '%oxid_nova.operations%');
    // The kernel gives the adapters of the domain modules to this controller when it loads the modules.
    $services->set(ModuleOperationController::class)->public();
    $services->set(CheckedParameters::class);
    $services->set(IdempotencyKeys::class);
    $services->set(IdempotentCall::class);

    // Authentication runs after the router and after the connection check, and before each controller.
    $services->set(ClientRegistry::class);
    $services->set(TokenStore::class)->arg('$lifetime', '%env(int:PLATFORM_TOKEN_LIFETIME)%');
    $services->set(Authenticator::class)
        ->tag('kernel.event_listener', ['event' => 'kernel.request', 'priority' => -16]);
    $services->set(TokenController::class)->public();
    $services->set(CreateClientCommand::class);
    $services->set(DisableClientCommand::class);
    $services->set(ReplaceCertificateCommand::class);
    $services->set(RevokeTokensCommand::class);
    $services->set(OperatorRecord::class);

    $services->set(PluginRegistry::class);
    $services->set(SigningKeyCommand::class);
    $services->set(RegistrationRules::class)
        ->arg('$plainHttpPermitted', '%env(bool:default::PLATFORM_DEV_API_WITHOUT_MTLS)%');
    $services->set(RegisterPluginController::class)->public();
    $services->set(ListPluginsController::class)->public();
    $services->set(GetPluginController::class)->public();
    $services->set(LastHandlerGuard::class);
    $services->set(PluginLifecycle::class);
    $services->set(EnablePluginController::class)->public();
    $services->set(DisablePluginController::class)->public();
    $services->set(UninstallPluginController::class)->public();

    $services->set(AuditEntries::class);
    $services->set(ExportAuditLogCommand::class);
    $services->set(ExportAuditLogController::class)->public();
    $services->set(AuditLog::class)->tag('kernel.event_listener', ['event' => 'kernel.response']);

    $services->set(Migrator::class)->arg('$migrationPaths', '%oxid_nova.migration_paths%');
    $services->set(MigrationLock::class)->arg('$dsn', '%env(DATABASE_URL)%');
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
