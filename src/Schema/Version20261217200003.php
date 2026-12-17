<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Schema;

use Doctrine\DBAL\Schema\Schema;
use OxidNova\KernelContracts\Migration;

/**
 * A plugin has no owner: the column "client_id" is not written any more (owner decision 2026-12-17). It
 * stays, without a value, until the next release removes it: during a rolling update a node of the
 * previous version still writes it, and a rollback to the previous image must find it.
 */
final class Version20261217200003 extends Migration
{
    public function getDescription(): string
    {
        return 'Plugin registry: a plugin row needs no client';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('kernel_plugins')->modifyColumn('client_id', ['notnull' => false]);
    }
}
