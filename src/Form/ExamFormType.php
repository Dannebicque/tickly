<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Exam;
use App\Entity\StudentList;
use App\Entity\User;
use App\Repository\StudentListRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Titre, date et liste d'élèves d'une épreuve ; à la création, le mode d'écriture préféré
 * ou un sujet existant à importer (vérifié avant d'être enregistré).
 *
 * @extends AbstractType<Exam>
 */
final class ExamFormType extends AbstractType
{
    /** Façons d'écrire le sujet dans l'éditeur de questions. */
    public const EDITOR_MODES = [
        'form' => ['Formulaire guidé', 'Le sujet se lit de haut en bas, chaque question se modifie sur place.'],
        'text' => ['Texte', 'Rapide à taper ou à coller : # question, puis + bonne réponse, - mauvaise.'],
        'latex' => ['LaTeX', 'Le sujet au format d\'Auto Multiple Choice, en lecture seule pour l\'instant. Pour reprendre un fichier .tex, choisissez-le ci-dessous.'],
    ];

    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'Titre de l\'épreuve',
                'empty_data' => '',
                'help' => 'Il apparaît en haut de chaque copie. Exemple : Probabilités, contrôle 3.',
                'attr' => ['autocomplete' => 'off', 'maxlength' => 150],
            ])
            ->add('examDate', DateType::class, [
                'label' => 'Date de l\'épreuve',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'help' => 'Facultative.',
                'invalid_message' => 'Indiquez une date valide, par exemple 18/12/2026.',
                'row_attr' => ['class' => 'field--date'],
            ])
            ->add('studentList', EntityType::class, [
                'label' => 'Liste d\'élèves',
                'class' => StudentList::class,
                'choice_label' => 'name',
                'query_builder' => static fn (StudentListRepository $lists) => $lists->ownedBy($options['owner']),
                'required' => false,
                'placeholder' => 'Aucune pour l\'instant',
                'help' => 'Elle sert à reconnaître les numéros cochés sur les copies. Vous pouvez la choisir plus tard.',
            ])
        ;

        if ($options['with_editor_mode']) {
            $builder->add('editorMode', ChoiceType::class, [
                'label' => 'Comment préférez-vous écrire les questions ?',
                'mapped' => false,
                'expanded' => true,
                'choices' => array_combine(array_map(static fn (array $m): string => $m[0], self::EDITOR_MODES), array_keys(self::EDITOR_MODES)),
                'data' => 'form',
                'help' => 'Vous pourrez changer de mode à tout moment : les trois affichent les mêmes questions.',
            ]);
            $builder->add('subjectFile', FileType::class, [
                'label' => 'Ou partez d\'un sujet existant (facultatif)',
                'mapped' => false,
                'required' => false,
                'help' => 'Fichier AMC-TXT, LaTeX d\'Auto Multiple Choice (.tex), GIFT de Moodle ou texte Tickly, 2 Mo au plus. Vous vérifierez les questions reconnues avant de les enregistrer.',
                'attr' => ['accept' => ImportFormType::ACCEPT],
                'constraints' => [new Assert\File(maxSize: ImportFormType::MAX_SIZE, maxSizeMessage: 'Le fichier dépasse 2 Mo.')],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Exam::class,
            'with_editor_mode' => false,
            'csrf_message' => 'Le formulaire a expiré. Envoyez-le à nouveau.',
        ]);
        $resolver->setRequired('owner');
        $resolver->setAllowedTypes('owner', User::class);
        $resolver->setAllowedTypes('with_editor_mode', 'bool');
    }
}
