<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206214428 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Conservation des scans : avertissement et effacement';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE scan_deposit ADD retention_warned_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE scan_file ADD retention_warned_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE scan_file ADD erased_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE scan_deposit DROP retention_warned_at');
        $this->addSql('ALTER TABLE scan_file DROP retention_warned_at');
        $this->addSql('ALTER TABLE scan_file DROP erased_at');
    }
}
