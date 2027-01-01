<?php

declare(strict_types=1);

namespace Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101073905 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add per-user popular and premieres network filters';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD popular_networks JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE users ADD premieres_networks JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP popular_networks');
        $this->addSql('ALTER TABLE users DROP premieres_networks');
    }
}
