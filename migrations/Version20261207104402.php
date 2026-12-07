<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207104402 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Annexes du sujet';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE subject_item ADD appendix_title VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE subject_item ADD appendix_body TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE subject_item ADD appendix_key VARCHAR(40) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE subject_item DROP appendix_title');
        $this->addSql('ALTER TABLE subject_item DROP appendix_body');
        $this->addSql('ALTER TABLE subject_item DROP appendix_key');
    }
}
