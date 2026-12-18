<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Schema;

use Doctrine\DBAL\Schema\Schema;
use OxidNova\KernelContracts\Migration;

/**
 * The cleanup (Maintenance\Retention) finds the old rows of "kernel_audit_log" by this index.
 */
final class Version20261218200003 extends Migration
{
    public function getDescription(): string
    {
        return 'Audit log: index on the time, for the cleanup and the export';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('kernel_audit_log')->addIndex(['occurred_at'], 'kernel_audit_log_time');
    }
}
