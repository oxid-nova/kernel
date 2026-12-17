<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Schema;

use Doctrine\DBAL\Schema\Schema;
use OxidNova\KernelContracts\Migration;

/**
 * The outbox table of the RabbitMQ transport (architecture document, section 17.2). Each installation has
 * it, so that a change of the transport needs no migration.
 */
final class Version20261217200002 extends Migration
{
    public function getDescription(): string
    {
        return 'Event bus: the outbox table of the RabbitMQ transport';
    }

    public function up(Schema $schema): void
    {
        $outbox = $schema->createTable('kernel_outbox');
        $outbox->addColumn('id', 'bigint', ['autoincrement' => true]);
        $outbox->addColumn('body', 'text');
        $outbox->addColumn('created_at', 'datetime_immutable');
        $outbox->addColumn('sent_at', 'datetime_immutable', ['notnull' => false]);
        $outbox->setPrimaryKey(['id']);
        // The relay worker and the queue lag read the unsent rows; the message rate reads the new rows.
        $outbox->addIndex(['sent_at', 'created_at'], 'kernel_outbox_unsent');
        $outbox->addIndex(['created_at'], 'kernel_outbox_created');
    }
}
