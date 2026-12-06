<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Identification des copies : choix de l'enseignant (élève de chaque copie, absences).
 */
final class Version20261206205627 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Choix de l\'enseignant à l\'identification des copies';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE exam ADD identification JSON DEFAULT \'{}\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE exam DROP identification');
    }
}
