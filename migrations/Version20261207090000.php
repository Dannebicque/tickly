<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Format\AmcScoring;
use App\Grading\Rules\RuleSet;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Barèmes détaillés enregistrés avec la syntaxe d'AMC (versions de développement) traduits dans celle de Tickly.
 */
final class Version20261207090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Barèmes détaillés traduits dans la syntaxe de Tickly';
    }

    public function up(Schema $schema): void
    {
        foreach (['scoring_single_strategy', 'scoring_multiple_strategy'] as $column) {
            $this->translate('exam', $column, "SELECT id, $column AS value, NULL AS type FROM exam WHERE $column <> ''");
        }
        foreach (['scoring_single', 'scoring_multiple', 'scoring'] as $column) {
            $this->translate('subject_item', $column, "SELECT id, $column AS value, NULL AS type FROM subject_item WHERE $column IS NOT NULL AND $column <> ''");
        }
        $this->translate('answer', 'scoring', "SELECT a.id, a.scoring AS value, q.type FROM answer a JOIN subject_item q ON q.id = a.question_id WHERE a.scoring IS NOT NULL AND a.scoring <> ''", true);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('La traduction des barèmes ne se défait pas.');
    }

    private function translate(string $table, string $column, string $select, bool $answer = false): void
    {
        foreach ($this->connection->fetchAllAssociative($select) as $row) {
            if ([] === RuleSet::problems((string) $row['value'], $answer)) {
                continue; // déjà dans la syntaxe de Tickly
            }
            [$text] = AmcScoring::toTickly((string) $row['value'], $answer, 'm' !== $row['type']);
            $this->addSql("UPDATE $table SET $column = ? WHERE id = ?", [$text, $row['id']]);
        }
    }
}
