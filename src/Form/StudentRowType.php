<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\ExamSettings;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Une ligne d'élève dans la modification d'une liste : nom, prénom, numéro, et « Retirer » pour un élève déjà inscrit.
 * Une ligne d'ajout laissée vide est ignorée.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class StudentRowType extends AbstractType
{
    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $text = static fn (string $label, int $max): array => [
            'label' => $label,
            'required' => false,
            'empty_data' => '',
            'attr' => ['autocomplete' => 'off', 'maxlength' => $max],
        ];
        $builder
            ->add('lastName', TextType::class, ['constraints' => [new Assert\Length(max: 100, maxMessage: 'Le nom ne doit pas dépasser {{ limit }} caractères.')]] + $text('Nom', 100))
            ->add('firstName', TextType::class, ['constraints' => [new Assert\Length(max: 100, maxMessage: 'Le prénom ne doit pas dépasser {{ limit }} caractères.')]] + $text('Prénom', 100))
            ->add('number', TextType::class, [
                'constraints' => [new Assert\Regex(
                    pattern: \sprintf('/^\d{%d,%d}$/', ExamSettings::MIN_ID_DIGITS, ExamSettings::MAX_ID_DIGITS),
                    message: \sprintf('Le numéro compte de %d à %d chiffres, sans espace.', ExamSettings::MIN_ID_DIGITS, ExamSettings::MAX_ID_DIGITS),
                )],
                'attr' => ['autocomplete' => 'off', 'inputmode' => 'numeric', 'maxlength' => ExamSettings::MAX_ID_DIGITS],
            ] + $text('Numéro', ExamSettings::MAX_ID_DIGITS));
        if ($options['removable']) {
            $builder->add('remove', CheckboxType::class, ['label' => 'Retirer', 'required' => false]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'removable' => false,
            'constraints' => [new Assert\Callback(self::validateRow(...))],
        ]);
        $resolver->setAllowedTypes('removable', 'bool');
    }

    /** @param array<string, mixed>|null $row */
    public static function validateRow(?array $row, ExecutionContextInterface $context): void
    {
        if (null === $row || true === ($row['remove'] ?? false)) {
            return;
        }
        $filled = '' !== trim((string) ($row['firstName'] ?? '')) || '' !== trim((string) ($row['number'] ?? ''));
        $exists = \array_key_exists('remove', $row);
        if ('' === trim((string) ($row['lastName'] ?? '')) && ($filled || $exists)) {
            $context->buildViolation('Indiquez le nom de l\'élève.')->atPath('[lastName]')->addViolation();
        }
    }
}
