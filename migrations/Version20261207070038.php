<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261207070038 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Note finale réglée comme dans AMC';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE exam ADD scoring_mark_max DOUBLE PRECISION DEFAULT 20 NOT NULL');
        $this->addSql('ALTER TABLE exam ADD scoring_mark_step DOUBLE PRECISION DEFAULT 0.25 NOT NULL');
        $this->addSql('ALTER TABLE exam ADD scoring_mark_rounding VARCHAR(1) DEFAULT \'n\' NOT NULL');
        $this->addSql('ALTER TABLE exam ADD scoring_mark_ceiling BOOLEAN DEFAULT true NOT NULL');
        $this->addSql('ALTER TABLE exam ADD scoring_mark_floor DOUBLE PRECISION DEFAULT 0');
        $this->addSql('ALTER TABLE exam ADD scoring_mark_null DOUBLE PRECISION DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE exam ADD scoring_mark_sufficient DOUBLE PRECISION DEFAULT NULL');
        $this->addSql('ALTER TABLE exam ADD scoring_mark_allow_empty SMALLINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE exam DROP scoring_mark_max');
        $this->addSql('ALTER TABLE exam DROP scoring_mark_step');
        $this->addSql('ALTER TABLE exam DROP scoring_mark_rounding');
        $this->addSql('ALTER TABLE exam DROP scoring_mark_ceiling');
        $this->addSql('ALTER TABLE exam DROP scoring_mark_floor');
        $this->addSql('ALTER TABLE exam DROP scoring_mark_null');
        $this->addSql('ALTER TABLE exam DROP scoring_mark_sufficient');
        $this->addSql('ALTER TABLE exam DROP scoring_mark_allow_empty');
    }
}
