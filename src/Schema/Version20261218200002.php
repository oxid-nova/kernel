<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Schema;

use Doctrine\DBAL\Schema\Schema;
use OxidNova\KernelContracts\Migration;

/**
 * The cleanup (Maintenance\Retention) finds the old rows of "kernel_idempotency_keys" by this index.
 */
final class Version20261218200002 extends Migration
{
    public function getDescription(): string
    {
        return 'Idempotency keys: index on the request time, for the cleanup';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('kernel_idempotency_keys')->addIndex(['created_at'], 'kernel_idempotency_keys_created');
    }
}
