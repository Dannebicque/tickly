<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Question;
use App\Exam\QuestionCounting;
use App\Exam\QuestionType;
use App\Grading\QuestionAdjustment;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Une question de l'écran « Ajuster le barème ». Une question rédigée garde ses points :
 * les cases imprimées sur la copie en dépendent.
 *
 * @extends AbstractType<QuestionAdjustment>
 */
final class QuestionGradingType extends AbstractType
{
    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Question $question */
        $question = $options['question'];
        $builder->add('counting', EnumType::class, [
            'class' => QuestionCounting::class,
            'label' => 'Dans les notes',
            'choice_label' => static fn (QuestionCounting $c): string => $c->label(),
        ]);
        if (QuestionType::Open === $question->getType()) {
            return;
        }

        $answers = $question->getAnswers()->count();
        $multiple = QuestionType::Multiple === $question->getType();
        $builder->add('points', NumberType::class, [
            'label' => 'Points',
            'html5' => false,
            'invalid_message' => 'Indiquez un nombre, par exemple 0,25.',
            'attr' => ['inputmode' => 'decimal'],
            'row_attr' => ['class' => 'field--narrow'],
        ]);
        if ($answers > 0) {
            $builder->add('correct', ChoiceType::class, [
                'property_path' => $multiple ? 'correct' : 'singleCorrect',
                'label' => $multiple ? 'Bonnes réponses' : 'Bonne réponse',
                'choices' => range(0, $answers - 1),
                'choice_label' => static fn (int $i): string => \sprintf('Réponse %d', $i + 1),
                'expanded' => true,
                'multiple' => $multiple,
                'required' => false,
                'placeholder' => false,
            ]);
        }
        $builder->add('scoring', TextType::class, [
            'label' => 'Barème détaillé de la question',
            'help' => 'Facultatif, par exemple juste=2, faux=-0.5. L\'emporte sur les points et les règles de l\'épreuve.',
            'required' => false,
            'empty_data' => '',
            'attr' => ['spellcheck' => 'false', 'autocomplete' => 'off', 'class' => 'code'],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => QuestionAdjustment::class, 'label' => false]);
        $resolver->setRequired('question');
        $resolver->setAllowedTypes('question', Question::class);
    }
}
