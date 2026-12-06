<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Nom affiché du compte.
 *
 * @extends AbstractType<User>
 */
final class ProfileFormType extends AbstractType
{
    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('displayName', TextType::class, [
            'label' => 'Votre nom',
            'empty_data' => '',
            'help' => 'Tel que vos élèves le connaissent. Exemple : Mme Durand.',
            'attr' => ['autocomplete' => 'name', 'maxlength' => 100],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'validation_groups' => ['Default'],
            'csrf_message' => 'Le formulaire a expiré. Envoyez-le à nouveau.',
        ]);
    }
}
