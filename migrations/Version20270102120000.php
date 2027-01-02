<?php

declare(strict_types=1);

namespace Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add queue fields and channel/status enums to notifications';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE notifications ADD channel VARCHAR(20) DEFAULT \'discord\' NOT NULL');
        $this->addSql('ALTER TABLE notifications ADD status VARCHAR(20) DEFAULT \'pending\' NOT NULL');
        $this->addSql('ALTER TABLE notifications ADD attempts SMALLINT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE notifications ADD next_attempt_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE notifications ADD claimed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE notifications ADD last_error TEXT DEFAULT NULL');
        $this->addSql(
            'UPDATE notifications SET status = CASE WHEN processed THEN \'sent\' ELSE \'pending\' END'
        );
        $this->addSql(
            'UPDATE notifications SET next_attempt_at = scheduled_time WHERE status = \'pending\''
        );
        $this->addSql('ALTER TABLE notifications DROP processed');
        $this->addSql('ALTER TABLE notifications ALTER channel DROP DEFAULT');
        $this->addSql(
            'CREATE INDEX idx_notifications_status_next_attempt_at ON notifications (status, next_attempt_at)'
        );
        $this->addSql(
            'CREATE INDEX idx_notifications_status_claimed_at ON notifications (status, claimed_at)'
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_notifications_status_claimed_at');
        $this->addSql('DROP INDEX idx_notifications_status_next_attempt_at');
        $this->addSql('ALTER TABLE notifications ADD processed BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('UPDATE notifications SET processed = (status = \'sent\')');
        $this->addSql('ALTER TABLE notifications DROP channel');
        $this->addSql('ALTER TABLE notifications DROP status');
        $this->addSql('ALTER TABLE notifications DROP attempts');
        $this->addSql('ALTER TABLE notifications DROP next_attempt_at');
        $this->addSql('ALTER TABLE notifications DROP claimed_at');
        $this->addSql('ALTER TABLE notifications DROP last_error');
    }
}
