<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Schema;

use Doctrine\DBAL\Schema\Schema;
use OxidNova\KernelContracts\Migration;

/**
 * Event delivery: the path in the merchant application that receives the events of a plugin, and the
 * signing key of the plugin, encrypted with the secret key of the installation. Both are empty for a
 * plugin that an earlier release registered: such a plugin has no subscription.
 */
final class Version20261218100001 extends Migration
{
    public function getDescription(): string
    {
        return 'Plugin registry: events endpoint and signing key of a plugin';
    }

    public function up(Schema $schema): void
    {
        $plugins = $schema->getTable('kernel_plugins');
        $plugins->addColumn('events_endpoint', 'text', ['notnull' => false]);
        $plugins->addColumn('signing_key', 'text', ['notnull' => false]);
    }
}
