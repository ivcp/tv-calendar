<?php

declare(strict_types=1);

namespace Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101092935 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add per-user popular and premieres country filters';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD popular_countries JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE users ADD premieres_countries JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP popular_countries');
        $this->addSql('ALTER TABLE users DROP premieres_countries');
    }
}
