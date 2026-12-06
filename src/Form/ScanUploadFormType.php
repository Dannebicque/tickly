<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Étape Scans : dépôt des fichiers du copieur (PDF) ou de photos (JPEG, PNG).
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class ScanUploadFormType extends AbstractType
{
    /** Même limite que upload_max_filesize (docker/frankenphp/conf.d/app.ini). */
    public const string MAX_SIZE = '100M';
    public const int MAX_FILES = 20;

    /** @param array<string, mixed> $options */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('files', FileType::class, [
            'label' => 'Fichiers de scans',
            'multiple' => true,
            'attr' => ['accept' => '.pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png'],
            'constraints' => [
                new Assert\Count(
                    min: 1,
                    max: self::MAX_FILES,
                    minMessage: 'Choisissez au moins un fichier de scans.',
                    maxMessage: 'Envoyez {{ limit }} fichiers au plus à la fois.',
                ),
                new Assert\All([
                    new Assert\File(
                        maxSize: self::MAX_SIZE,
                        mimeTypes: ['application/pdf', 'image/jpeg', 'image/png'],
                        maxSizeMessage: 'Le fichier {{ name }} dépasse 100 Mo : scannez-le en plusieurs fois.',
                        mimeTypesMessage: 'Le fichier {{ name }} n\'est ni un PDF, ni une image JPEG ou PNG.',
                        uploadIniSizeErrorMessage: 'Un fichier dépasse 100 Mo : scannez-le en plusieurs fois.',
                    ),
                ]),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_message' => 'Le formulaire a expiré. Choisissez à nouveau vos fichiers.',
            'upload_max_size_message' => static fn (): string => 'Les fichiers envoyés dépassent la taille permise : envoyez-les en plusieurs fois.',
        ]);
    }
}
