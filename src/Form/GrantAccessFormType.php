<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\AccessGrant;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Offrir un accès complet (administration) : motif obligatoire et durée.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class GrantAccessFormType extends AbstractType
{
    public const string UNTIL_DATE = 'date';
    public const string FOREVER = 'sans-fin';

    /** Durées proposées : valeur => [libellé, intervalle]. */
    public const array DURATIONS = [
        '3-mois' => ['3 mois', 'P3M'],
        '6-mois' => ['6 mois', 'P6M'],
        '1-an' => ['1 an', 'P1Y'],
    ];

    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $choices = ['Sans fin' => self::FOREVER];
        foreach (self::DURATIONS as $value => [$label]) {
            $choices[$label] = $value;
        }
        $choices['Jusqu\'à une date'] = self::UNTIL_DATE;

        $builder
            ->add('reason', TextareaType::class, [
                'label' => 'Motif',
                'help' => 'Par exemple « Collègue du département MMI ». Visible des super-admins seulement. 200 caractères au plus.',
                'attr' => ['rows' => 2, 'maxlength' => AccessGrant::REASON_MAX_LENGTH],
                'constraints' => [
                    new Assert\NotBlank(message: 'Indiquez le motif de l\'accès offert.'),
                    new Assert\Length(max: AccessGrant::REASON_MAX_LENGTH, maxMessage: 'Le motif ne doit pas dépasser {{ limit }} caractères.'),
                ],
            ])
            ->add('duration', ChoiceType::class, [
                'label' => 'Durée',
                'expanded' => true,
                'choices' => $choices,
                'data' => self::FOREVER,
                'help' => 'Avec une échéance, l\'accès prend fin le soir du dernier jour, sans autre action.',
                'constraints' => [new Assert\NotBlank(message: 'Choisissez une durée.')],
            ])
            ->add('until', DateType::class, [
                'label' => 'Dernier jour d\'accès (si « Jusqu\'à une date »)',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'invalid_message' => 'Indiquez une date valide, par exemple 30/06/2027.',
            ])
            ->add('notify', CheckboxType::class, [
                'label' => 'Prévenir par e-mail',
                'required' => false,
                'data' => true,
                'help' => 'Un e-mail maintenant, puis un rappel 14 jours avant l\'échéance s\'il y en a une.',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_message' => 'Le formulaire a expiré. Envoyez-le à nouveau.',
            'constraints' => [new Assert\Callback(self::validateUntil(...))],
        ]);
    }

    /** Dernier jour inclus, ou null pour un accès sans fin. */
    public static function expiresOn(string $duration, ?\DateTimeImmutable $until, \DateTimeImmutable $now = new \DateTimeImmutable()): ?\DateTimeImmutable
    {
        return match (true) {
            self::FOREVER === $duration => null,
            self::UNTIL_DATE === $duration => $until,
            default => AccessGrant::today($now)->add(new \DateInterval(self::DURATIONS[$duration][1] ?? 'P1Y')),
        };
    }

    /** @param array<string, mixed> $data */
    public static function validateUntil(array $data, ExecutionContextInterface $context): void
    {
        if (self::UNTIL_DATE !== ($data['duration'] ?? null)) {
            return;
        }
        $until = $data['until'] ?? null;
        if (!$until instanceof \DateTimeImmutable) {
            $context->buildViolation('Indiquez le dernier jour d\'accès.')->atPath('[until]')->addViolation();
        } elseif ($until->format('Y-m-d') < AccessGrant::today()->format('Y-m-d')) {
            $context->buildViolation('Le dernier jour d\'accès ne peut pas être passé.')->atPath('[until]')->addViolation();
        }
    }
}
