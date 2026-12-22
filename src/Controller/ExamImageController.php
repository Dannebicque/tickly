<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Exam;
use App\Entity\User;
use App\Exam\ExamImages;
use App\Exam\InvalidImageException;
use App\Repository\ExamRepository;
use App\Storage\AccountStorage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Images des sujets : envoi depuis l'éditeur, affichage dans l'aperçu.
 *
 * L'envoi reste permis sur une épreuve verrouillée : une image ajoutée ne change rien
 * tant que le texte du sujet ne la cite pas, et ce texte est protégé par ExamLock.
 */
#[Route('/epreuves/{slug}/images')]
final class ExamImageController extends AbstractController
{
    public function __construct(
        private readonly ExamRepository $exams,
        private readonly ExamImages $images,
        private readonly AccountStorage $accountStorage,
    ) {
    }

    /** Envoi d'une image (multipart, champ « image »). Le jeton CSRF est celui de l'éditeur, en en-tête X-CSRF-Token. */
    #[Route('', name: 'app_exam_image_upload', methods: ['POST'], format: 'json')]
    public function upload(Request $request, #[CurrentUser] User $user, string $slug): JsonResponse
    {
        $exam = $this->find($user, $slug);
        if (!$this->isCsrfTokenValid('subject-'.$exam->getId(), (string) $request->headers->get('X-CSRF-Token'))) {
            return $this->json(['error' => 'La session a expiré. Rechargez la page pour envoyer l\'image.'], Response::HTTP_FORBIDDEN);
        }
        $file = $request->files->get('image');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            return $this->json(['error' => 'Aucune image reçue : choisissez un fichier PNG ou JPEG de 2 Mo au plus.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (null !== $refusal = $this->accountStorage->refuse($user, (int) $file->getSize())) {
            return $this->json(['error' => $refusal], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $name = $this->images->store($exam, $file);
        } catch (InvalidImageException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->json(['name' => $name, 'url' => $this->generateUrl('app_exam_image', ['slug' => $slug, 'name' => $name])]);
    }

    #[Route('/{name}', name: 'app_exam_image', methods: ['GET'])]
    public function show(#[CurrentUser] User $user, string $slug, string $name): BinaryFileResponse
    {
        $path = $this->images->path($this->find($user, $slug), $name)
            ?? throw $this->createNotFoundException('Image introuvable.');

        // Nom tiré du contenu : l'image ne change jamais sous ce nom
        $response = new BinaryFileResponse($path, headers: [
            'Content-Type' => str_ends_with($name, '.png') ? 'image/png' : 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->setMaxAge(31536000);
        $response->headers->addCacheControlDirective('immutable');

        return $response;
    }

    private function find(User $user, string $slug): Exam
    {
        return $this->exams->findOneByOwnerAndSlug($user, $slug)
            ?? throw $this->createNotFoundException(\sprintf('Épreuve « %s » introuvable.', $slug));
    }
}
