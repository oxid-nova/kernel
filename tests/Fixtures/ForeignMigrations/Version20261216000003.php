<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Fixtures\ForeignMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A migration that does not extend the base class of the kernel contracts.
 */
final class Version20261216000003 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE fixture_foreign (id INT NOT NULL)');
    }
}
