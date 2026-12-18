<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Schema;

use Doctrine\DBAL\Schema\Schema;
use OxidNova\KernelContracts\Migration;

/**
 * A plugin has no owner (owner decision 2026-12-17). Release 0.4.0 stopped to write the column
 * "client_id"; this release removes it, with its foreign key.
 */
final class Version20261218100006 extends Migration
{
    public function getDescription(): string
    {
        return 'Plugin registry: the column of the plugin owner is removed';
    }

    public function up(Schema $schema): void
    {
        $plugins = $schema->getTable('kernel_plugins');
        $plugins->removeForeignKey('kernel_plugins_client');
        $plugins->dropColumn('client_id');
    }
}
