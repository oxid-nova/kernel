<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Schema;

use Doctrine\DBAL\Schema\Schema;
use OxidNova\KernelContracts\Migration;

/**
 * The delivery queue: one row for each event and each plugin that gets it. The row holds the event as
 * JSON, because with the RabbitMQ transport the event is in no other table of the runtime. The states are
 * "waiting", "delivered" and "dead" (architecture document, section 17.3 rule 5).
 */
final class Version20261218100003 extends Migration
{
    public function getDescription(): string
    {
        return 'Event delivery: the delivery queue of the plugins';
    }

    public function up(Schema $schema): void
    {
        $deliveries = $schema->createTable('kernel_deliveries');
        $deliveries->addColumn('id', 'bigint', ['autoincrement' => true]);
        $deliveries->addColumn('plugin_id', 'string', ['length' => 32]);
        $deliveries->addColumn('event_id', 'string', ['length' => 36]);
        $deliveries->addColumn('body', 'text');
        $deliveries->addColumn('on_disabled', 'string', ['length' => 8]);
        $deliveries->addColumn('state', 'string', ['length' => 16]);
        $deliveries->addColumn('attempts', 'integer', ['default' => 0]);
        $deliveries->addColumn('created_at', 'datetime_immutable');
        $deliveries->addColumn('available_at', 'datetime_immutable');
        $deliveries->addColumn('claimed_until', 'datetime_immutable', ['notnull' => false]);
        $deliveries->addColumn('finished_at', 'datetime_immutable', ['notnull' => false]);
        $deliveries->setPrimaryKey(['id']);
        // The next event of a plugin, and the number of its waiting events.
        $deliveries->addIndex(['plugin_id', 'state', 'id'], 'kernel_deliveries_plugin');
        // Waiting events that are too old, and the dead events.
        $deliveries->addIndex(['state', 'created_at'], 'kernel_deliveries_age');
        // Delivered events after the retention time.
        $deliveries->addIndex(['state', 'finished_at'], 'kernel_deliveries_finished');
    }
}
