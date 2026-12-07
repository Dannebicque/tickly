<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261207051541 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adresse e-mail confirmée (comptes existants tenus pour confirmés)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD email_verified_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        // Les comptes créés avant la confirmation ne sont pas relancés
        $this->addSql('UPDATE app_user SET email_verified_at = created_at');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP email_verified_at');
    }
}
