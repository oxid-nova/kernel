<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Schema;

use Doctrine\DBAL\Schema\Schema;
use OxidNova\KernelContracts\Migration;

/**
 * The event subscriptions of the plugins, from the "events" list of each manifest (architecture document,
 * sections 9.6.1 and 9.6.4 rule 3). No foreign key: the uninstall removes the rows of its plugin.
 */
final class Version20261218100002 extends Migration
{
    public function getDescription(): string
    {
        return 'Event delivery: the subscriptions of the plugins';
    }

    public function up(Schema $schema): void
    {
        $subscriptions = $schema->createTable('kernel_subscriptions');
        $subscriptions->addColumn('plugin_id', 'string', ['length' => 32]);
        $subscriptions->addColumn('event', 'string', ['length' => 128]);
        $subscriptions->addColumn('version', 'integer');
        $subscriptions->addColumn('on_disabled', 'string', ['length' => 8]);
        $subscriptions->setPrimaryKey(['plugin_id', 'event', 'version']);
        // The worker asks for the subscribers of one event.
        $subscriptions->addIndex(['event', 'version'], 'kernel_subscriptions_event');
    }
}
