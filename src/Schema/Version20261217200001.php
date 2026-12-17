<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Schema;

use Doctrine\DBAL\Schema\Schema;
use OxidNova\KernelContracts\Migration;

/**
 * The table of the Doctrine transport of Symfony Messenger. With the default transport it is the outbox
 * (architecture document, section 17.2, note). The columns are the ones that Messenger reads and writes.
 */
final class Version20261217200001 extends Migration
{
    public function getDescription(): string
    {
        return 'Event bus: the table of the database transport';
    }

    public function up(Schema $schema): void
    {
        $messages = $schema->createTable('kernel_messages');
        $messages->addColumn('id', 'bigint', ['autoincrement' => true]);
        $messages->addColumn('body', 'text');
        $messages->addColumn('headers', 'text');
        $messages->addColumn('queue_name', 'string', ['length' => 190]);
        $messages->addColumn('created_at', 'datetime_immutable');
        $messages->addColumn('available_at', 'datetime_immutable');
        $messages->addColumn('delivered_at', 'datetime_immutable', ['notnull' => false]);
        $messages->setPrimaryKey(['id']);
        // The columns that the workers query (section 17.1, database transport rule 2), and the queue metrics.
        $messages->addIndex(['queue_name', 'available_at'], 'kernel_messages_queue');
        $messages->addIndex(['delivered_at', 'available_at'], 'kernel_messages_pending');
        $messages->addIndex(['created_at'], 'kernel_messages_created');
    }
}
