<?php

declare(strict_types=1);

namespace App\Controller;

use App\Deposit\DepositPageState;
use App\Deposit\PageAttacher;
use App\Deposit\PendingReason;
use App\Deposit\SortScanDeposit;
use App\Entity\Exam;
use App\Entity\ScanDeposit;
use App\Entity\User;
use App\Form\ScanUploadFormType;
use App\Repository\ExamRepository;
use App\Repository\ScanDepositRepository;
use App\Retention\ScanRetention;
use App\Scan\ScanStorage;
use App\Storage\AccountStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Dépôt de scans depuis l'accueil, toutes épreuves confondues : chaque page rejoint son
 * épreuve par son QR code ; les autres attendent d'être rattachées à la main.
 */
#[Route('/depots')]
final class ScanDepositController extends AbstractController
{
    public function __construct(
        private readonly ScanDepositRepository $deposits,
        private readonly ExamRepository $exams,
        private readonly ScanStorage $storage,
        private readonly EntityManagerInterface $entityManager,
        private readonly MessageBusInterface $bus,
        private readonly AccountStorage $accountStorage,
    ) {
    }

    #[Route('', name: 'app_deposit_index', methods: ['GET', 'POST'])]
    public function index(Request $request, #[CurrentUser] User $user, PageAttacher $attacher): Response
    {
        $form = $this->createForm(ScanUploadFormType::class, options: ['action' => $this->generateUrl('app_deposit_index')]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var list<UploadedFile> $uploads */
            $uploads = $form->get('files')->getData();
            if (null !== $refusal = $this->accountStorage->refuse($user, array_sum(array_map(static fn (UploadedFile $f): int => (int) $f->getSize(), $uploads)))) {
                $form->get('files')->addError(new FormError($refusal));
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var list<UploadedFile> $uploads */
            $uploads = $form->get('files')->getData();
            $deposits = [];
            foreach ($uploads as $upload) {
                $deposits[] = $deposit = $this->storage->storeDeposit($user, $upload);
                $this->entityManager->persist($deposit);
            }
            $this->entityManager->flush();
            foreach ($deposits as $deposit) {
                $this->bus->dispatch(new SortScanDeposit((int) $deposit->getId()));
            }
            $this->addFlash('ok', 1 === \count($deposits) ? 'Fichier reçu : chaque page va rejoindre son épreuve.' : \sprintf('%d fichiers reçus : chaque page va rejoindre son épreuve.', \count($deposits)));

            return $this->redirectToRoute('app_deposit_index', status: Response::HTTP_SEE_OTHER);
        }

        $deposits = $this->deposits->findByOwner($user);
        $exams = [];
        $targets = [];
        foreach ($this->exams->findByOwner($user) as $exam) {
            $exams[(int) $exam->getId()] = $exam;
            if (null !== $pages = $attacher->pagesPerCopy($exam)) {
                $targets[] = ['exam' => $exam, 'copies' => \count($pages), 'pages' => max($pages)];
            }
        }
        $pending = [];
        foreach ($deposits as $deposit) {
            foreach ($deposit->pagesIn(DepositPageState::Pending) as $page) {
                $pending[] = ['deposit' => $deposit, 'page' => $page, 'reason' => PendingReason::tryFrom((string) $page['reason']) ?? PendingReason::Unknown];
            }
        }

        return $this->render('scan_deposit/index.html.twig', [
            'form' => $form,
            'deposits' => $deposits,
            'exams' => $exams,
            'targets' => $targets,
            'pending' => $pending,
            'stalledBefore' => new \DateTimeImmutable('-2 minutes'),
            'nextErasure' => ScanRetention::nextErasure($deposits),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{id<\d+>}/pages/{filePage<\d+>}.png', name: 'app_deposit_thumb', methods: ['GET'])]
    public function thumb(#[CurrentUser] User $user, int $id, int $filePage): BinaryFileResponse
    {
        $deposit = $this->find($user, $id);
        $path = $this->storage->thumbPath($deposit, $deposit->page($filePage)['thumb'] ?? null);
        if (null === $path) {
            throw $this->createNotFoundException('Vignette introuvable.');
        }

        $response = new BinaryFileResponse($path, headers: ['Content-Type' => 'image/png']);
        $response->setPrivate();

        return $response;
    }

    #[Route('/{id<\d+>}/pages/{filePage<\d+>}', name: 'app_deposit_page', methods: ['POST'])]
    public function page(Request $request, #[CurrentUser] User $user, int $id, int $filePage, PageAttacher $attacher): Response
    {
        $deposit = $this->find($user, $id);
        $page = $deposit->page($filePage);
        if (null === $page || DepositPageState::Pending->value !== $page['state']) {
            $this->addFlash('info', 'Cette page a déjà été traitée.');
        } elseif (!$this->isCsrfTokenValid(\sprintf('deposit-page-%d-%d', $id, $filePage), $request->request->getString('_token'))) {
            $this->addFlash('warn', 'La demande a expiré. Recommencez.');
        } elseif ($request->request->has('dismiss')) {
            $this->storage->removeThumb($deposit, $page['thumb']);
            $deposit->dismissPage($filePage);
            $this->entityManager->flush();
            $this->addFlash('ok', \sprintf('Page %d de « %s » écartée.', $filePage, $deposit->getOriginalName()));
        } else {
            $exam = $this->exams->findOneBy(['owner' => $user, 'id' => $request->request->getInt('exam')]);
            $problem = $exam instanceof Exam
                ? $attacher->attach($deposit, $filePage, $exam, $request->request->getInt('copy'), $request->request->getInt('page'))
                : 'Choisissez l\'épreuve de cette page.';
            if (null !== $problem) {
                $this->addFlash('err', $problem);
            } else {
                \assert($exam instanceof Exam);
                $this->addFlash('ok', \sprintf('Page rattachée à « %s », copie n° %d : la lecture commence.', $exam->getTitle(), $request->request->getInt('copy')));
            }
        }

        return $this->redirectToRoute('app_deposit_index', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id<\d+>}/relire', name: 'app_deposit_retry', methods: ['POST'])]
    public function retry(Request $request, #[CurrentUser] User $user, int $id): Response
    {
        $deposit = $this->find($user, $id);
        if ($this->isCsrfTokenValid('deposit-retry-'.$id, $request->request->getString('_token'))) {
            if (!$deposit->getStatus()->isPending() || null !== $deposit->getError()) {
                $deposit->requeue();
                $this->entityManager->flush();
            }
            $this->bus->dispatch(new SortScanDeposit($id));
            $this->addFlash('ok', \sprintf('Nouveau tri de « %s » demandé.', $deposit->getOriginalName()));
        } else {
            $this->addFlash('warn', 'La demande a expiré. Cliquez à nouveau sur « Relire ».');
        }

        return $this->redirectToRoute('app_deposit_index', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id<\d+>}/supprimer', name: 'app_deposit_delete', methods: ['POST'])]
    public function delete(Request $request, #[CurrentUser] User $user, int $id): Response
    {
        $deposit = $this->find($user, $id);
        if ($this->isCsrfTokenValid('deposit-delete-'.$id, $request->request->getString('_token'))) {
            $this->storage->removeDeposit($deposit);
            $this->entityManager->remove($deposit);
            $this->entityManager->flush();
            $this->addFlash('ok', \sprintf('Fichier « %s » retiré. Les pages déjà rattachées restent dans leur épreuve.', $deposit->getOriginalName()));
        } else {
            $this->addFlash('warn', 'La demande a expiré. Cliquez à nouveau sur « Retirer ».');
        }

        return $this->redirectToRoute('app_deposit_index', status: Response::HTTP_SEE_OTHER);
    }

    private function find(User $user, int $id): ScanDeposit
    {
        return $this->deposits->findOwned($user, $id) ?? throw $this->createNotFoundException('Dépôt introuvable.');
    }
}
