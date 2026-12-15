<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Supprimer une épreuve : recopier son nom confirme qu'il s'agit de la bonne.
 *
 * Espaces en trop et casse ne comptent pas : on vérifie l'intention, pas la frappe.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class DeleteExamFormType extends AbstractType
{
    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $title = (string) $options['exam_title'];
        $expected = self::normalize($title);

        $builder->add('title', TextType::class, [
            'label' => 'Nom de l\'épreuve',
            'help' => \sprintf('Recopiez « %s » pour confirmer.', $title),
            'attr' => ['autocomplete' => 'off', 'spellcheck' => 'false'],
            'constraints' => [new Assert\Sequentially([
                new Assert\NotBlank(message: 'Recopiez le nom de l\'épreuve pour confirmer la suppression.'),
                new Assert\Callback(static function (mixed $value, ExecutionContextInterface $context) use ($expected): void {
                    if (\is_string($value) && self::normalize($value) !== $expected) {
                        $context->addViolation('Le nom recopié ne correspond pas à celui de l\'épreuve.');
                    }
                }),
            ])],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('exam_title');
        $resolver->setAllowedTypes('exam_title', 'string');
        $resolver->setDefaults([
            'csrf_message' => 'La demande a expiré. Confirmez à nouveau la suppression.',
        ]);
    }

    private static function normalize(string $title): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($title)));
    }
}
