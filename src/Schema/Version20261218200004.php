<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Schema;

use Doctrine\DBAL\Schema\Schema;
use OxidNova\KernelContracts\Migration;

/**
 * The operator can disable an API client (architecture document, section 16.3.3 rule 5). A client with a
 * time in this column gets no token, and its tokens are not valid.
 */
final class Version20261218200004 extends Migration
{
    public function getDescription(): string
    {
        return 'Clients: the time at which the operator disabled the client';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('kernel_clients')->addColumn('disabled_at', 'datetime_immutable', ['notnull' => false]);
    }
}
