<?php

declare(strict_types=1);

namespace Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231112231 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add per-user calendar weight preference columns';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD popular_weight_level VARCHAR(10) DEFAULT NULL');
        $this->addSql('ALTER TABLE users ADD premieres_weight_level VARCHAR(10) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP popular_weight_level');
        $this->addSql('ALTER TABLE users DROP premieres_weight_level');
    }
}
