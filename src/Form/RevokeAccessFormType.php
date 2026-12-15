<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\AccessGrant;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Retirer un accès complet offert (administration) : le motif va au journal.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class RevokeAccessFormType extends AbstractType
{
    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('reason', TextareaType::class, [
            'label' => 'Motif du retrait',
            'help' => 'Visible des super-admins seulement. 200 caractères au plus.',
            'attr' => ['rows' => 2, 'maxlength' => AccessGrant::REASON_MAX_LENGTH],
            'constraints' => [
                new Assert\NotBlank(message: 'Indiquez le motif du retrait.'),
                new Assert\Length(max: AccessGrant::REASON_MAX_LENGTH, maxMessage: 'Le motif ne doit pas dépasser {{ limit }} caractères.'),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_message' => 'Le formulaire a expiré. Envoyez-le à nouveau.']);
    }
}
