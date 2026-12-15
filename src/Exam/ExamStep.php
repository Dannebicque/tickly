<?php

declare(strict_types=1);

namespace App\Exam;

/**
 * Les sept étapes d'une épreuve : la « ligne de métro » affichée en tête de chaque écran.
 *
 * Les étapes ne sont jamais bloquantes : l'interface signale ce qui manque au lieu
 * d'interdire l'accès.
 */
enum ExamStep: string
{
    case Questions = 'questions';
    case Layout = 'mise-en-page';
    case Print = 'impression';
    case Scans = 'scans';
    case Verification = 'verification';
    case Identification = 'identification';
    case Grades = 'notes';

    public function label(): string
    {
        return match ($this) {
            self::Questions => 'Questions',
            self::Layout => 'Mise en page',
            self::Print => 'Impression',
            self::Scans => 'Scans',
            self::Verification => 'Vérification',
            self::Identification => 'Identification',
            self::Grades => 'Notes',
        };
    }

    /** Titre complet de l'écran (balise <title> et <h1>). */
    public function title(): string
    {
        return match ($this) {
            self::Questions => 'Questions',
            self::Layout => 'Mise en page et barème',
            self::Print => 'Imprimer les copies',
            self::Scans => 'Scans des copies',
            self::Verification => 'Vérification',
            self::Identification => 'Identification des copies',
            self::Grades => 'Notes',
        };
    }

    /** Libellé de l'action qui fait avancer l'épreuve quand cette étape est la suivante. */
    public function nextAction(): string
    {
        return match ($this) {
            self::Questions => 'Écrire les questions',
            self::Layout => 'Régler la mise en page',
            self::Print => 'Générer les copies',
            self::Scans => 'Déposer les scans',
            self::Verification => 'Vérifier les cases',
            self::Identification => 'Contrôler les copies',
            self::Grades => 'Voir les notes',
        };
    }

    public function route(): string
    {
        return 'app_exam_'.str_replace('-', '_', $this->value);
    }

    /** Position de l'étape, de 0 à 6. */
    public function index(): int
    {
        return (int) array_search($this, self::cases(), true);
    }

    public function number(): int
    {
        return $this->index() + 1;
    }

    /** Étape d'avant, null pour la première. */
    public function previous(): ?self
    {
        return self::cases()[$this->index() - 1] ?? null;
    }

    /** Étape d'après, null pour la dernière. */
    public function next(): ?self
    {
        return self::cases()[$this->index() + 1] ?? null;
    }

    public static function count(): int
    {
        return \count(self::cases());
    }
}
