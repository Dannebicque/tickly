<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Nouvelle liste d'élèves : son nom, puis un fichier CSV ou les cellules collées d'un tableur.
 * « Voir l'aperçu » lit la liste sans l'enregistrer ; « Créer la liste » l'enregistre.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class StudentListImportFormType extends AbstractType
{
    public const string MAX_SIZE = '2M';

    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Nom de la liste',
                'empty_data' => '',
                'help' => 'Exemple : Terminale, groupe 2.',
                'attr' => ['autocomplete' => 'off', 'maxlength' => 120],
                'constraints' => [
                    new Assert\NotBlank(message: 'Donnez un nom à la liste, par exemple Terminale, groupe 2.'),
                    new Assert\Length(max: 120, maxMessage: 'Le nom ne doit pas dépasser {{ limit }} caractères.'),
                ],
            ])
            ->add('file', FileType::class, [
                'label' => 'Fichier CSV',
                'required' => false,
                'help' => 'Export de votre tableur ou de votre logiciel de vie scolaire, 2 Mo au plus.',
                'attr' => ['accept' => '.csv,.txt,.tsv,text/csv,text/plain'],
                // Le contenu est contrôlé à la lecture : pas de détection du type MIME, peu fiable pour le CSV
                'constraints' => [new Assert\File(maxSize: self::MAX_SIZE, maxSizeMessage: 'Le fichier dépasse 2 Mo.')],
            ])
            ->add('source', TextareaType::class, [
                'label' => 'Ou collez les cellules de votre tableur',
                'required' => false,
                'empty_data' => '',
                'help' => 'Une ligne par élève : numéro, nom et prénom. Une première ligne d\'en-têtes est conseillée.',
                'attr' => ['class' => 'code code--short', 'spellcheck' => 'false', 'rows' => 8],
                'constraints' => [new Assert\Length(max: 500000, maxMessage: 'Le texte est trop long (500 000 caractères au plus).')],
            ])
            ->add('preview', SubmitType::class, ['label' => 'Voir l\'aperçu'])
            ->add('create', SubmitType::class, ['label' => 'Créer la liste'])
            ->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
                $form = $event->getForm();
                if (null === $form->get('file')->getData() && '' === trim((string) $form->get('source')->getData())) {
                    $form->get('file')->addError(new FormError('Choisissez un fichier ou collez la liste des élèves.'));
                }
            })
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_message' => 'Le formulaire a expiré. Envoyez-le à nouveau.',
        ]);
    }
}
