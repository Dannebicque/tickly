<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Nombre de chiffres du numéro d'élève, réglable par épreuve (8 par défaut).
 */
final class Version20261206210621 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Nombre de chiffres du numéro d\'élève par épreuve';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE exam ADD layout_id_digits SMALLINT DEFAULT 8 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE exam DROP layout_id_digits');
    }
}
