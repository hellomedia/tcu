<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Status pack: cron_run table (state of the cron jobs, read by /_check/crons)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE cron_run (command VARCHAR(100) NOT NULL, watched_since TIMESTAMP(0) WITH TIME ZONE NOT NULL, last_run_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, last_success_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, failing_since TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, last_error TEXT DEFAULT NULL, PRIMARY KEY (command))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE cron_run');
    }
}
