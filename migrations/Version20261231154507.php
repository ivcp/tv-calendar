<?php

declare(strict_types=1);

namespace Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231154507 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add per-user popular and premieres genre filters';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD popular_genres JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE users ADD premieres_genres JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP popular_genres');
        $this->addSql('ALTER TABLE users DROP premieres_genres');
    }
}
