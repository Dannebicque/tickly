<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Modifier une liste d'élèves : son nom, chaque élève (ou le retirer), et quelques lignes pour en ajouter.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class StudentListEditFormType extends AbstractType
{
    public const int NEW_ROWS = 3;

    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Nom de la liste',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'off', 'maxlength' => 120],
                'constraints' => [
                    new Assert\NotBlank(message: 'Donnez un nom à la liste, par exemple Terminale, groupe 2.'),
                    new Assert\Length(max: 120, maxMessage: 'Le nom ne doit pas dépasser {{ limit }} caractères.'),
                ],
            ])
            ->add('students', CollectionType::class, [
                'entry_type' => StudentRowType::class,
                'entry_options' => ['removable' => true],
                'label' => false,
            ])
            ->add('newStudents', CollectionType::class, [
                'entry_type' => StudentRowType::class,
                'label' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_message' => 'Le formulaire a expiré. Envoyez-le à nouveau.',
            'constraints' => [new Assert\Callback(self::validateNumbers(...))],
        ]);
    }

    /**
     * Deux élèves gardés ne peuvent pas avoir le même numéro : la copie ne saurait pas à qui revenir.
     *
     * @param array{students?: list<array<string, mixed>>, newStudents?: list<array<string, mixed>>}|null $data
     */
    public static function validateNumbers(?array $data, ExecutionContextInterface $context): void
    {
        $seen = [];
        foreach (['students', 'newStudents'] as $group) {
            foreach ($data[$group] ?? [] as $i => $row) {
                $number = trim((string) ($row['number'] ?? ''));
                if ('' === $number || true === ($row['remove'] ?? false)) {
                    continue;
                }
                if (isset($seen[$number])) {
                    $context->buildViolation(\sprintf('Le numéro %s est déjà celui de %s.', $number, $seen[$number]))
                        ->atPath(\sprintf('[%s][%d][number]', $group, $i))->addViolation();
                    continue;
                }
                $seen[$number] = trim(($row['firstName'] ?? '').' '.($row['lastName'] ?? ''));
            }
        }
    }
}
