<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Schema;

use Doctrine\DBAL\Schema\Schema;
use OxidNova\KernelContracts\Migration;

/**
 * The worker reads the events that are not processed, oldest first: in the order of the availability
 * time and then of the row ID. The index now ends with the row ID, so that each engine reads the next
 * batch in the order of the index and sorts nothing. The queue lag reads the first entry of the same index.
 */
final class Version20261218100004 extends Migration
{
    public function getDescription(): string
    {
        return 'Event bus: one index for the consumer and the queue lag of the database transport';
    }

    public function up(Schema $schema): void
    {
        $messages = $schema->getTable('kernel_messages');
        $messages->addIndex(['delivered_at', 'available_at', 'id'], 'kernel_messages_unprocessed');
        $messages->dropIndex('kernel_messages_pending');
    }
}
