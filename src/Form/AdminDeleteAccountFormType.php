<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Supprimer un compte à la demande de la personne (administration, RGPD).
 *
 * Motif obligatoire (journal d'audit), adresse du compte recopiée pour éviter une erreur de fiche,
 * et l'envoi préalable de ses données à la personne, proposé par défaut.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class AdminDeleteAccountFormType extends AbstractType
{
    public const int REASON_MAX_LENGTH = 200;

    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var string $email */
        $email = $options['account_email'];

        $builder
            ->add('reason', TextareaType::class, [
                'label' => 'Motif de la suppression',
                'help' => 'Par exemple : « Demande par e-mail du 15 décembre ». Gardé au journal. 200 caractères au plus.',
                'attr' => ['rows' => 3, 'maxlength' => self::REASON_MAX_LENGTH],
                'constraints' => [
                    new Assert\NotBlank(message: 'Indiquez le motif de la suppression.'),
                    new Assert\Length(max: self::REASON_MAX_LENGTH, maxMessage: 'Le motif ne doit pas dépasser {{ limit }} caractères.'),
                ],
            ])
            ->add('confirmEmail', TextType::class, [
                'label' => 'Adresse e-mail du compte, recopiée',
                'help' => \sprintf('Recopiez %s pour confirmer.', $email),
                'attr' => ['autocomplete' => 'off', 'spellcheck' => 'false', 'autocapitalize' => 'none'],
                'constraints' => [
                    new Assert\NotBlank(message: 'Recopiez l\'adresse e-mail du compte.'),
                    new Assert\Callback(static function (mixed $value, ExecutionContextInterface $context) use ($email): void {
                        if (\is_string($value) && '' !== trim($value) && mb_strtolower(trim($value)) !== mb_strtolower($email)) {
                            $context->addViolation('L\'adresse ne correspond pas à celle du compte.');
                        }
                    }),
                ],
            ])
            ->add('sendExport', CheckboxType::class, [
                'label' => 'Envoyer d\'abord ses données à la personne',
                'help' => 'Un lien vers une archive ZIP (sujets, notes, listes d\'élèves), valable 7 jours, part à son adresse. Vous ne voyez ni le lien ni l\'archive.',
                'required' => false,
                'data' => true,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('account_email');
        $resolver->setAllowedTypes('account_email', 'string');
        $resolver->setDefaults(['csrf_message' => 'Le formulaire a expiré. Envoyez-le à nouveau.']);
    }
}
