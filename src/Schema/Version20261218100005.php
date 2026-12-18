<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Schema;

use Doctrine\DBAL\Schema\Schema;
use OxidNova\KernelContracts\Migration;

/**
 * The relay worker reads the unsent events, oldest first: in the order of the creation time and then of
 * the row ID. Sent rows now stay for the retention time. The index now ends with the row ID, so that each
 * engine reads the next batch in the order of the index and sorts nothing. The queue lag reads the first
 * entry of the same index.
 */
final class Version20261218100005 extends Migration
{
    public function getDescription(): string
    {
        return 'Event bus: one index for the relay worker and the queue lag of the RabbitMQ transport';
    }

    public function up(Schema $schema): void
    {
        $outbox = $schema->getTable('kernel_outbox');
        $outbox->addIndex(['sent_at', 'created_at', 'id'], 'kernel_outbox_relay');
        $outbox->dropIndex('kernel_outbox_unsent');
    }
}
