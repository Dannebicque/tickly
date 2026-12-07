<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261207064545 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Barèmes AMC : épreuve, section, question et réponse';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE answer ADD scoring TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE exam ADD scoring_single_strategy TEXT DEFAULT \'\' NOT NULL');
        $this->addSql('ALTER TABLE exam ADD scoring_multiple_strategy TEXT DEFAULT \'\' NOT NULL');
        $this->addSql('ALTER TABLE subject_item ADD scoring_single TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE subject_item ADD scoring_multiple TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE subject_item ADD scoring TEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE answer DROP scoring');
        $this->addSql('ALTER TABLE exam DROP scoring_single_strategy');
        $this->addSql('ALTER TABLE exam DROP scoring_multiple_strategy');
        $this->addSql('ALTER TABLE subject_item DROP scoring_single');
        $this->addSql('ALTER TABLE subject_item DROP scoring_multiple');
        $this->addSql('ALTER TABLE subject_item DROP scoring');
    }
}
