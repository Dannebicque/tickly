<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Suspendre un compte (administration) : le motif est obligatoire, il va au journal d'audit.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class SuspendAccountFormType extends AbstractType
{
    public const int REASON_MAX_LENGTH = 200;

    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('reason', TextareaType::class, [
            'label' => 'Motif de la suspension',
            'help' => 'Visible des super-admins seulement, dans la fiche et le journal. 200 caractères au plus.',
            'attr' => ['rows' => 3, 'maxlength' => self::REASON_MAX_LENGTH],
            'constraints' => [
                new Assert\NotBlank(message: 'Indiquez le motif de la suspension.'),
                new Assert\Length(max: self::REASON_MAX_LENGTH, maxMessage: 'Le motif ne doit pas dépasser {{ limit }} caractères.'),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_message' => 'Le formulaire a expiré. Envoyez-le à nouveau.']);
    }
}
