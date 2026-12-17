<?php

declare(strict_types=1);

namespace App\Form;

use App\Format\SubjectFormat;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Import d'un sujet : fichier ou texte collé, format (deviné par défaut), ajout ou remplacement.
 * Deux boutons : « Vérifier » montre les questions reconnues sans rien enregistrer, « Importer » enregistre.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class ImportFormType extends AbstractType
{
    public const MAX_SIZE = '2M';
    /** Fichiers acceptés : texte Tickly ou AMC-TXT, GIFT, LaTeX d'AMC. */
    public const ACCEPT = '.txt,.gift,.tex,text/plain,text/x-tex,application/x-tex';
    /** Le texte d'un fichier de 2 Mo revient dans le champ après la vérification : même limite. */
    public const MAX_TEXT = 2000000;

    /**
     * Valeurs de départ ; le texte vérifié revient dans le champ, avec le format reconnu.
     *
     * @return array{source: string, format: string, placement: string}
     */
    public static function data(string $source = '', string $format = 'auto', string $placement = 'append'): array
    {
        return ['source' => $source, 'format' => $format, 'placement' => $placement];
    }

    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $formats = ['Le deviner automatiquement' => 'auto'];
        foreach (SubjectFormat::cases() as $format) {
            $formats[$format->label()] = $format->value;
        }

        $builder
            ->add('file', FileType::class, [
                'label' => 'Fichier',
                'required' => false,
                'help' => 'Fichier texte (.txt, .gift) ou LaTeX (.tex), 2 Mo au plus.',
                'attr' => ['accept' => self::ACCEPT],
                // Le contenu est contrôlé à la lecture (texte UTF-8) : pas de détection du type MIME
                'constraints' => [new Assert\File(maxSize: self::MAX_SIZE, maxSizeMessage: 'Le fichier dépasse 2 Mo.')],
            ])
            ->add('source', TextareaType::class, [
                'label' => 'Ou collez le texte',
                'required' => false,
                'empty_data' => '',
                'attr' => ['class' => 'code code--short', 'spellcheck' => 'false', 'rows' => 10],
                'constraints' => [new Assert\Length(max: self::MAX_TEXT, maxMessage: 'Le texte est trop long (2 millions de caractères au plus).')],
            ])
            ->add('format', ChoiceType::class, [
                'label' => 'Format',
                'choices' => $formats,
            ])
            ->add('placement', ChoiceType::class, [
                'label' => 'Questions déjà écrites',
                'expanded' => true,
                'choices' => [
                    'Ajouter les questions importées à la fin' => 'append',
                    'Remplacer tout le sujet' => 'replace',
                ],
            ])
            ->add('check', SubmitType::class, ['label' => 'Vérifier'])
            ->add('save', SubmitType::class, ['label' => 'Importer'])
            ->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
                $form = $event->getForm();
                if (null === $form->get('file')->getData() && '' === trim((string) $form->get('source')->getData())) {
                    $form->get('file')->addError(new FormError('Choisissez un fichier ou collez le texte du sujet.'));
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
