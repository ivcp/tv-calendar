<?php

declare(strict_types=1);

namespace Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101103600 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add per-user show hover details preference';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD show_hover_details BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP show_hover_details');
    }
}
