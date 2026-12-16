<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Matchs: cancelled flag (will not be played, no points)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE interfac_match ADD cancelled BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE interfac_match DROP cancelled');
    }
}
