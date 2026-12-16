<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Fixtures\FailingMigrations;

use Doctrine\DBAL\Schema\Schema;
use OxidNova\KernelContracts\Migration;

/**
 * The first statement is valid, the second one fails.
 */
final class Version20261216000002 extends Migration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE fixture_half (id INT NOT NULL)');
        $this->addSql('INSERT INTO fixture_table_that_is_missing (id) VALUES (1)');
    }
}
