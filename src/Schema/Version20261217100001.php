<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Schema;

use Doctrine\DBAL\Schema\Schema;
use OxidNova\KernelContracts\Migration;

/**
 * Plugin lifecycle. A client can be the client of a merchant module: it is linked to the plugin by the
 * plugin name, so that the operator can create it before the plugin is registered. A plugin row has a
 * revision for optimistic concurrency. An audit entry names the plugin of the call.
 */
final class Version20261217100001 extends Migration
{
    public function getDescription(): string
    {
        return 'Plugin lifecycle: client of a plugin, plugin revision, plugin of an audit entry';
    }

    public function up(Schema $schema): void
    {
        $clients = $schema->getTable('kernel_clients');
        $clients->addColumn('plugin_name', 'string', ['length' => 190, 'notnull' => false]);
        $clients->addIndex(['plugin_name'], 'kernel_clients_plugin');

        $schema->getTable('kernel_plugins')->addColumn('revision', 'integer', ['default' => 0]);

        $schema->getTable('kernel_audit_log')->addColumn('plugin_id', 'string', ['length' => 32, 'notnull' => false]);
    }
}
