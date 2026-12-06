<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Inscription d'un enseignant : nom, adresse e-mail, mot de passe.
 *
 * @extends AbstractType<User>
 */
final class RegistrationFormType extends AbstractType
{
    public const PASSWORD_MIN_LENGTH = 12;

    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('displayName', TextType::class, [
                'label' => 'Votre nom',
                'empty_data' => '',
                'help' => 'Tel que vos élèves le connaissent. Exemple : Mme Durand.',
                'attr' => ['autocomplete' => 'name', 'maxlength' => 100],
            ])
            ->add('email', EmailType::class, [
                'label' => 'Adresse e-mail',
                'empty_data' => '',
                'help' => 'Elle sert à vous connecter.',
                'attr' => ['autocomplete' => 'email', 'inputmode' => 'email', 'spellcheck' => 'false'],
            ])
            ->add('plainPassword', PasswordType::class, [
                'label' => 'Mot de passe',
                'help' => \sprintf('Au moins %d caractères. Une phrase de quelques mots est facile à retenir.', self::PASSWORD_MIN_LENGTH),
                'mapped' => false,
                'attr' => ['autocomplete' => 'new-password', 'minlength' => self::PASSWORD_MIN_LENGTH],
                'constraints' => [
                    new Assert\NotBlank(message: 'Choisissez un mot de passe.'),
                    new Assert\Length(
                        min: self::PASSWORD_MIN_LENGTH,
                        max: 4096,
                        minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.',
                        maxMessage: 'Le mot de passe est trop long.',
                    ),
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'csrf_message' => 'Le formulaire a expiré. Envoyez-le à nouveau.',
        ]);
    }
}
