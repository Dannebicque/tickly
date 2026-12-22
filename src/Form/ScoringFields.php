<?php

declare(strict_types=1);

namespace App\Form;

use App\Exam\FinalGrade;
use App\Exam\MarkRounding;
use App\Exam\MultipleChoiceRule;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Champs du barème et de la note finale (App\Entity\Scoring), communs aux écrans
 * « Mise en page et barème » et « Ajuster le barème ».
 */
final class ScoringFields
{
    /**
     * @param FormBuilderInterface<mixed> $builder
     * @param string                      $path    chemin de l'objet Scoring dans les données du formulaire (« scoring. »)
     */
    public static function add(FormBuilderInterface $builder, string $path): void
    {
        $checkbox = static fn (string $label): array => ['label' => $label, 'required' => false];
        $enum = static fn (string $class, string $label): array => [
            'class' => $class,
            'label' => $label,
            'choice_label' => static fn (MultipleChoiceRule|FinalGrade|MarkRounding $c): string => $c->label(),
        ];
        $number = static fn (string $property, string $label, string $help, bool $required = true): array => [
            'property_path' => $path.$property,
            'label' => $label,
            'help' => $help,
            'required' => $required,
            'html5' => false,
            'invalid_message' => 'Indiquez un nombre, par exemple 0,25.',
            'attr' => ['inputmode' => 'decimal'],
            'row_attr' => ['class' => 'field--narrow'],
        ];

        $builder
            ->add('multipleRule', EnumType::class, ['property_path' => $path.'multipleRule', 'attr' => ['data-scoring-preview-target' => 'field', 'data-param' => 'regle']] + $enum(MultipleChoiceRule::class, 'Questions à plusieurs réponses'))
            ->add('singleWrongPenalty', ChoiceType::class, [
                'property_path' => $path.'singleWrongPenalty',
                'label' => 'Réponse fausse à une question à choix unique',
                'choices' => ['0 point' => 0.0, '−0,25 point' => 0.25, '−0,5 point' => 0.5],
                'attr' => ['data-scoring-preview-target' => 'field', 'data-param' => 'penalite'],
            ])
            ->add('singleStrategy', TextType::class, [
                'property_path' => $path.'singleStrategy',
                'label' => 'Questions à une seule réponse',
                'help' => 'Par exemple juste=2, faux=-1 : 2 points si juste, −1 si faux. Complète la règle ci-dessus.',
                'required' => false,
                'empty_data' => '',
                'attr' => ['spellcheck' => 'false', 'autocomplete' => 'off', 'class' => 'code', 'data-scoring-preview-target' => 'field', 'data-param' => 'unique'],
            ])
            ->add('multipleStrategy', TextType::class, [
                'property_path' => $path.'multipleStrategy',
                'label' => 'Questions à plusieurs réponses',
                'help' => 'Par exemple retrait=3 ou formule=max(0, BONNES-MAUVAISES). Remplace la règle ci-dessus pour les réglages donnés.',
                'required' => false,
                'empty_data' => '',
                'attr' => ['spellcheck' => 'false', 'autocomplete' => 'off', 'class' => 'code', 'data-scoring-preview-target' => 'field', 'data-param' => 'plusieurs'],
            ])
            ->add('finalGrade', EnumType::class, ['property_path' => $path.'finalGrade'] + $enum(FinalGrade::class, 'Note finale'))
            ->add('markMax', NumberType::class, $number('markMax', 'Note sur', '20 pour une note sur 20, 0 pour garder le total des points.'))
            ->add('markStep', NumberType::class, $number('markStep', 'Arrondie au', '0,25 pour le quart de point, 1 pour le point entier.'))
            ->add('markRounding', EnumType::class, ['property_path' => $path.'markRounding'] + $enum(MarkRounding::class, 'Arrondi'))
            ->add('markCeiling', CheckboxType::class, ['property_path' => $path.'markCeiling'] + $checkbox('Ne pas dépasser la note maximale'))
            ->add('markFloor', NumberType::class, $number('markFloor', 'Note minimale', 'Vide pour accepter une note négative.', false))
            ->add('markNull', NumberType::class, $number('markNull', 'Note d\'une copie à 0 point', '0 le plus souvent.'))
            ->add('markSufficient', NumberType::class, $number('markSufficient', 'Total qui donne la note maximale', 'Par exemple 15 pour un sujet sur 18 points. Vide : le total du sujet.', false))
            ->add('markAllowEmpty', IntegerType::class, [
                'property_path' => $path.'markAllowEmpty',
                'label' => 'Questions sans réponse retirées du calcul',
                'help' => 'Jusqu\'à ce nombre de questions laissées sans réponse ne comptent ni dans le total ni dans le maximum.',
                'invalid_message' => 'Indiquez un nombre entier de questions.',
                'attr' => ['min' => 0, 'max' => 100, 'inputmode' => 'numeric'],
                'row_attr' => ['class' => 'field--narrow'],
            ])
        ;
    }
}
