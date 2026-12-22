<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Question;
use App\Grading\GradingSettings;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Écran « Ajuster le barème » : règles, note finale et chaque question, sur une copie des réglages
 * de l'épreuve (GradingSettings). Rien ne touche l'épreuve avant « Enregistrer ».
 *
 * @extends AbstractType<GradingSettings>
 */
final class GradingFormType extends AbstractType
{
    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        ScoringFields::add($builder, 'scoring.');

        $questions = $builder->create('questions', FormType::class, ['label' => false]);
        foreach ($options['questions'] as $i => $question) {
            $questions->add((string) $i, QuestionGradingType::class, ['property_path' => '['.$i.']', 'question' => $question]);
        }
        $builder->add($questions);
        // Barème enregistré à l'ouverture de la page (GradingTrials::base) : un changement fait ailleurs se voit à l'envoi
        $builder->add('base', HiddenType::class, ['mapped' => false, 'data' => $options['base']]);

        // « Essayer » d'abord : c'est lui que déclenche la touche Entrée
        $builder
            ->add('try', SubmitType::class, ['label' => 'Essayer sur les copies'])
            ->add('save', SubmitType::class, ['label' => 'Enregistrer et recalculer les notes'])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => GradingSettings::class,
            'csrf_message' => 'Le formulaire a expiré. Envoyez-le à nouveau.',
        ]);
        $resolver->setRequired(['questions', 'base']);
        $resolver->setAllowedTypes('base', 'string');
        $resolver->setAllowedTypes('questions', Question::class.'[]');
    }
}
