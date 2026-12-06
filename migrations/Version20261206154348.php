<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Vérification des scans : image des pages à vérifier et décisions de l'enseignant.
 */
final class Version20261206154348 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Image des pages à vérifier et décisions de l\'enseignant';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE scan_page ADD image VARCHAR(40) DEFAULT NULL');
        $this->addSql('ALTER TABLE scan_page ADD decisions JSON DEFAULT \'{}\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE scan_page DROP image');
        $this->addSql('ALTER TABLE scan_page DROP decisions');
    }
}
