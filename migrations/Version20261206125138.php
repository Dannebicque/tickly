<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Copies générées : graine du mélange et date de génération.
 */
final class Version20261206125138 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Graine du mélange et date de génération des copies';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE exam ADD shuffle_seed INT DEFAULT NULL');
        $this->addSql('ALTER TABLE exam ADD copies_generated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE exam DROP shuffle_seed');
        $this->addSql('ALTER TABLE exam DROP copies_generated_at');
    }
}
