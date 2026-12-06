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
 * Nouveau mot de passe : après un lien « mot de passe oublié », ou depuis le compte
 * (le mot de passe actuel est alors demandé).
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class NewPasswordFormType extends AbstractType
{
    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['ask_current']) {
            $builder->add('currentPassword', PasswordType::class, [
                'label' => 'Mot de passe actuel',
                'attr' => ['autocomplete' => 'current-password'],
                'constraints' => [new Assert\Sequentially([
                    new Assert\NotBlank(message: 'Indiquez votre mot de passe actuel.'),
                    new UserPassword(message: 'Le mot de passe actuel est incorrect.'),
                ])],
            ]);
        }
        $builder->add('plainPassword', PasswordType::class, [
            'label' => 'Nouveau mot de passe',
            'help' => \sprintf('Au moins %d caractères. Une phrase de quelques mots est facile à retenir.', RegistrationFormType::PASSWORD_MIN_LENGTH),
            'attr' => ['autocomplete' => 'new-password', 'minlength' => RegistrationFormType::PASSWORD_MIN_LENGTH],
            'constraints' => [
                new Assert\NotBlank(message: 'Choisissez un mot de passe.'),
                new Assert\Length(
                    min: RegistrationFormType::PASSWORD_MIN_LENGTH,
                    max: 4096,
                    minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.',
                    maxMessage: 'Le mot de passe est trop long.',
                ),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'ask_current' => false,
            'csrf_message' => 'Le formulaire a expiré. Envoyez-le à nouveau.',
        ]);
        $resolver->setAllowedTypes('ask_current', 'bool');
    }
}
