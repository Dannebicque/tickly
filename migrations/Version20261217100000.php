<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Lignes de réponse des questions rédigées : hauteur de ligne et pointillés';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE subject_item ADD line_height DOUBLE PRECISION DEFAULT NULL');
        $this->addSql('ALTER TABLE subject_item ADD dotted_lines BOOLEAN DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE subject_item DROP line_height');
        $this->addSql('ALTER TABLE subject_item DROP dotted_lines');
    }
}
