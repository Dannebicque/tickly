<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Mot de passe oublié : l'adresse du compte.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class PasswordResetRequestFormType extends AbstractType
{
    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('email', EmailType::class, [
            'label' => 'Adresse e-mail',
            'help' => 'Celle qui sert à vous connecter.',
            'empty_data' => '',
            'attr' => ['autocomplete' => 'email', 'inputmode' => 'email', 'spellcheck' => 'false'],
            'constraints' => [
                new Assert\NotBlank(message: 'Indiquez votre adresse e-mail.'),
                new Assert\Email(message: "Cette adresse e-mail n'est pas valide. Exemple : prenom.nom@exemple.fr."),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_message' => 'Le formulaire a expiré. Envoyez-le à nouveau.']);
    }
}
