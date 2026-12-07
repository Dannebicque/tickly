<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Supprimer son compte : le mot de passe confirme que c'est bien vous.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class DeleteAccountFormType extends AbstractType
{
    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('currentPassword', PasswordType::class, [
            'label' => 'Votre mot de passe',
            'help' => 'Pour confirmer que c\'est bien vous.',
            'attr' => ['autocomplete' => 'current-password'],
            'constraints' => [new Assert\Sequentially([
                new Assert\NotBlank(message: 'Indiquez votre mot de passe.'),
                new UserPassword(message: 'Le mot de passe est incorrect.'),
            ])],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_message' => 'Le formulaire a expiré. Envoyez-le à nouveau.']);
    }
}
