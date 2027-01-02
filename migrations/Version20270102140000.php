<?php

declare(strict_types=1);

namespace Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add Telegram chat id to users';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD telegram_chat_id VARCHAR(32) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP telegram_chat_id');
    }
}
