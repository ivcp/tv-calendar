<?php

declare(strict_types=1);

namespace Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101144235 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add ICS calendar feed token and filter preference to users';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD ics_token VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE users ADD ics_notifications_only BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_1483A5E9F1E0A2BB ON users (ics_token)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_1483A5E9F1E0A2BB');
        $this->addSql('ALTER TABLE users DROP ics_token');
        $this->addSql('ALTER TABLE users DROP ics_notifications_only');
    }
}
