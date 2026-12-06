<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Exam;
use App\Entity\ExamSettings;
use App\Exam\AnswerSheet;
use App\Exam\FinalGrade;
use App\Exam\MultipleChoiceRule;
use App\Exam\PaperTemplate;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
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
            'choice_label' => static fn (AnswerSheet|PaperTemplate|MultipleChoiceRule|FinalGrade $c): string => $c->label(),
        ];

        $builder
            ->add('shuffleQuestions', CheckboxType::class, ['property_path' => 'settings.shuffleQuestions'] + $checkbox('Mélanger l\'ordre des questions'))
            ->add('shuffleAnswers', CheckboxType::class, ['property_path' => 'settings.shuffleAnswers'] + $checkbox('Mélanger l\'ordre des réponses'))
            ->add('copies', IntegerType::class, [
                'property_path' => 'settings.copies',
                'label' => 'Nombre de copies',
                'required' => false,
                'invalid_message' => 'Indiquez un nombre entier de copies.',
                'attr' => ['min' => 1, 'max' => 2000, 'inputmode' => 'numeric'],
            ])
            ->add('idDigits', IntegerType::class, [
                'property_path' => 'settings.idDigits',
                'label' => 'Chiffres du numéro d\'élève',
                'help' => 'De 4 à 12, comme les numéros de vos élèves (8 par défaut). Les copies déjà imprimées gardent l\'ancien nombre.',
                'invalid_message' => 'Indiquez un nombre entier de chiffres.',
                'attr' => ['min' => ExamSettings::MIN_ID_DIGITS, 'max' => ExamSettings::MAX_ID_DIGITS, 'inputmode' => 'numeric'],
                'row_attr' => ['class' => 'field--narrow'],
            ])
            ->add('answerSheet', EnumType::class, ['property_path' => 'settings.answerSheet'] + $enum(AnswerSheet::class, 'Feuille réponse', true))
            ->add('template', EnumType::class, ['property_path' => 'settings.template'] + $enum(PaperTemplate::class, 'Gabarit', true))
            ->add('showPoints', CheckboxType::class, ['property_path' => 'settings.showPoints'] + $checkbox('Afficher le barème sur la copie'))
            ->add('multipleRule', EnumType::class, ['property_path' => 'scoring.multipleRule'] + $enum(MultipleChoiceRule::class, 'Questions à plusieurs réponses', false))
            ->add('singleWrongPenalty', ChoiceType::class, [
                'property_path' => 'scoring.singleWrongPenalty',
                'label' => 'Réponse fausse à une question à choix unique',
                'choices' => ['0 point' => 0.0, '−0,25 point' => 0.25, '−0,5 point' => 0.5],
            ])
            ->add('finalGrade', EnumType::class, ['property_path' => 'scoring.finalGrade'] + $enum(FinalGrade::class, 'Note finale', false))
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Exam::class,
            'csrf_message' => 'Le formulaire a expiré. Envoyez-le à nouveau.',
        ]);
    }
}
