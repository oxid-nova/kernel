<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Fixtures\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OxidNova\KernelContracts\Migration;

final class Version20261216000001 extends Migration
{
    public function up(Schema $schema): void
    {
        $table = $schema->createTable('fixture_item');
        $table->addColumn('sku', 'string', ['length' => 64]);
        $table->setPrimaryKey(['sku']);
    }
}
