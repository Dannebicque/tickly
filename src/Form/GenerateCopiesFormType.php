<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Exam;
use App\Print\CopyBuilder;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\IsTrue;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Étape Impression : nombre de copies à générer, choisi librement.
 * Il ne dépend pas de la liste d'élèves ; les copies nominatives viendront avec elle, en option.
 *
 * @extends AbstractType<Exam>
 */
final class GenerateCopiesFormType extends AbstractType
{
    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('copies', IntegerType::class, [
            'property_path' => 'settings.copies',
            'label' => 'Nombre de copies',
            'help' => \sprintf('De 1 à %d. Prévoyez quelques copies de réserve.', CopyBuilder::MAX_COPIES),
            'invalid_message' => 'Indiquez un nombre entier de copies, par exemple 35.',
            'constraints' => [new NotBlank(message: 'Indiquez le nombre de copies à générer.')],
            'attr' => ['min' => 1, 'max' => CopyBuilder::MAX_COPIES, 'inputmode' => 'numeric'],
            'row_attr' => ['class' => 'field--narrow'],
        ]);
        if ($options['regenerate']) {
            // Les copies ont déjà été générées (et peut-être imprimées) : confirmation explicite
            $builder->add('understood', CheckboxType::class, [
                'mapped' => false,
                'label' => 'J\'ai compris : les copies déjà imprimées ne correspondront plus si le sujet a changé',
                'constraints' => [new IsTrue(message: 'Cochez la case pour confirmer que vous générez les copies à nouveau.')],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Exam::class,
            'regenerate' => false,
            'csrf_message' => 'Le formulaire a expiré. Cliquez à nouveau sur « Générer les copies ».',
        ]);
        $resolver->setAllowedTypes('regenerate', 'bool');
    }
}
