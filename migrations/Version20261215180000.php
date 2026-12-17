<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Consigne de section ; ordre fixe des questions d\'une section et des réponses d\'une question';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE subject_item ADD intro TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE subject_item ADD questions_in_order BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE subject_item ADD answers_in_order BOOLEAN DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE subject_item DROP intro');
        $this->addSql('ALTER TABLE subject_item DROP questions_in_order');
        $this->addSql('ALTER TABLE subject_item DROP answers_in_order');
    }
}
