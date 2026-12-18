<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Schema;

use Doctrine\DBAL\Schema\Schema;
use OxidNova\KernelContracts\Migration;

/**
 * The cleanup (Maintenance\Retention) finds the old rows of "kernel_tokens" by this index.
 */
final class Version20261218200001 extends Migration
{
    public function getDescription(): string
    {
        return 'Tokens: index on the end time, for the cleanup';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('kernel_tokens')->addIndex(['expires_at'], 'kernel_tokens_expiry');
    }
}
