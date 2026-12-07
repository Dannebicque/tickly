<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Exam;
use App\Entity\ExamSettings;
use App\Exam\AnswerSheet;
use App\Exam\FinalGrade;
use App\Exam\MarkRounding;
use App\Exam\MultipleChoiceRule;
use App\Exam\PaperTemplate;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Écran « Mise en page et barème » : réglages intégrés à l'épreuve (ExamSettings, Scoring).
 * Le gabarit Twig place chaque champ ; les libellés viennent des énumérations.
 *
 * @extends AbstractType<Exam>
 */
final class LayoutFormType extends AbstractType
{
    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $checkbox = static fn (string $label): array => ['label' => $label, 'required' => false];
        $enum = static fn (string $class, string $label, bool $expanded): array => [
            'class' => $class,
            'label' => $label,
            'expanded' => $expanded,
            'choice_label' => static fn (AnswerSheet|PaperTemplate|MultipleChoiceRule|FinalGrade|MarkRounding $c): string => $c->label(),
        ];

        $number = static fn (string $property, string $label, string $help, bool $required = true): array => [
            'property_path' => 'scoring.'.$property,
            'label' => $label,
            'help' => $help,
            'required' => $required,
            'html5' => false,
            'invalid_message' => 'Indiquez un nombre, par exemple 0,25.',
            'attr' => ['inputmode' => 'decimal'],
            'row_attr' => ['class' => 'field--narrow'],
        ];

        // Copies générées : la mise en page est verrouillée (un champ désactivé ignore ce qui est envoyé)
        $locked = ['disabled' => true === $options['locked']];

        $builder
            ->add('shuffleQuestions', CheckboxType::class, $locked + ['property_path' => 'settings.shuffleQuestions'] + $checkbox('Mélanger l\'ordre des questions'))
            ->add('shuffleAnswers', CheckboxType::class, $locked + ['property_path' => 'settings.shuffleAnswers'] + $checkbox('Mélanger l\'ordre des réponses'))
            ->add('copies', IntegerType::class, $locked + [
                'property_path' => 'settings.copies',
                'label' => 'Nombre de copies',
                'required' => false,
                'invalid_message' => 'Indiquez un nombre entier de copies.',
                'attr' => ['min' => 1, 'max' => 2000, 'inputmode' => 'numeric'],
            ])
            ->add('idDigits', IntegerType::class, $locked + [
                'property_path' => 'settings.idDigits',
                'label' => 'Chiffres du numéro d\'élève',
                'help' => 'De 4 à 12, comme les numéros de vos élèves (8 par défaut). Les copies déjà imprimées gardent l\'ancien nombre.',
                'invalid_message' => 'Indiquez un nombre entier de chiffres.',
                'attr' => ['min' => ExamSettings::MIN_ID_DIGITS, 'max' => ExamSettings::MAX_ID_DIGITS, 'inputmode' => 'numeric'],
                'row_attr' => ['class' => 'field--narrow'],
            ])
            ->add('answerSheet', EnumType::class, $locked + ['property_path' => 'settings.answerSheet'] + $enum(AnswerSheet::class, 'Feuille réponse', true))
            ->add('template', EnumType::class, $locked + ['property_path' => 'settings.template'] + $enum(PaperTemplate::class, 'Gabarit', true))
            ->add('showPoints', CheckboxType::class, $locked + ['property_path' => 'settings.showPoints'] + $checkbox('Afficher le barème sur la copie'))
            ->add('multipleRule', EnumType::class, ['property_path' => 'scoring.multipleRule', 'attr' => ['data-scoring-preview-target' => 'field', 'data-param' => 'regle']] + $enum(MultipleChoiceRule::class, 'Questions à plusieurs réponses', false))
            ->add('singleWrongPenalty', ChoiceType::class, [
                'property_path' => 'scoring.singleWrongPenalty',
                'label' => 'Réponse fausse à une question à choix unique',
                'choices' => ['0 point' => 0.0, '−0,25 point' => 0.25, '−0,5 point' => 0.5],
                'attr' => ['data-scoring-preview-target' => 'field', 'data-param' => 'penalite'],
            ])
            ->add('singleStrategy', TextType::class, [
                'property_path' => 'scoring.singleStrategy',
                'label' => 'Questions à une seule réponse',
                'help' => 'Par exemple juste=2, faux=-1 : 2 points si juste, −1 si faux. Complète la règle ci-dessus.',
                'required' => false,
                'empty_data' => '',
                'attr' => ['spellcheck' => 'false', 'autocomplete' => 'off', 'class' => 'code', 'data-scoring-preview-target' => 'field', 'data-param' => 'unique'],
            ])
            ->add('multipleStrategy', TextType::class, [
                'property_path' => 'scoring.multipleStrategy',
                'label' => 'Questions à plusieurs réponses',
                'help' => 'Par exemple retrait=3 ou formule=max(0, BONNES-MAUVAISES). Remplace la règle ci-dessus pour les réglages donnés.',
                'required' => false,
                'empty_data' => '',
                'attr' => ['spellcheck' => 'false', 'autocomplete' => 'off', 'class' => 'code', 'data-scoring-preview-target' => 'field', 'data-param' => 'plusieurs'],
            ])
            ->add('finalGrade', EnumType::class, ['property_path' => 'scoring.finalGrade'] + $enum(FinalGrade::class, 'Note finale', false))
            ->add('markMax', NumberType::class, $number('markMax', 'Note sur', '20 pour une note sur 20, 0 pour garder le total des points.'))
            ->add('markStep', NumberType::class, $number('markStep', 'Arrondie au', '0,25 pour le quart de point, 1 pour le point entier.'))
            ->add('markRounding', EnumType::class, ['property_path' => 'scoring.markRounding'] + $enum(MarkRounding::class, 'Arrondi', false))
            ->add('markCeiling', CheckboxType::class, ['property_path' => 'scoring.markCeiling'] + $checkbox('Ne pas dépasser la note maximale'))
            ->add('markFloor', NumberType::class, $number('markFloor', 'Note minimale', 'Vide pour accepter une note négative.', false))
            ->add('markNull', NumberType::class, $number('markNull', 'Note d\'une copie à 0 point', '0 le plus souvent.'))
            ->add('markSufficient', NumberType::class, $number('markSufficient', 'Total qui donne la note maximale', 'Par exemple 15 pour un sujet sur 18 points. Vide : le total du sujet.', false))
            ->add('markAllowEmpty', IntegerType::class, [
                'property_path' => 'scoring.markAllowEmpty',
                'label' => 'Questions sans réponse retirées du calcul',
                'help' => 'Jusqu\'à ce nombre de questions laissées sans réponse ne comptent ni dans le total ni dans le maximum.',
                'invalid_message' => 'Indiquez un nombre entier de questions.',
                'attr' => ['min' => 0, 'max' => 100, 'inputmode' => 'numeric'],
                'row_attr' => ['class' => 'field--narrow'],
            ])
        ;

        // Copies générées et scans déposés : changer le barème change des notes déjà calculées
        if (true === $options['regrade']) {
            $builder->add('regrade', CheckboxType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Recalculer les notes déjà obtenues avec ce barème',
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Exam::class,
            'csrf_message' => 'Le formulaire a expiré. Envoyez-le à nouveau.',
            'locked' => false,
            'regrade' => false,
        ]);
        $resolver->setAllowedTypes('locked', 'bool');
        $resolver->setAllowedTypes('regrade', 'bool');
    }
}
