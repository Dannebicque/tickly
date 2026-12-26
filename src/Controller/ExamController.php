<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Exam;
use App\Entity\Question;
use App\Entity\ScanFile;
use App\Entity\ScanPage;
use App\Entity\User;
use App\Exam\Appendices;
use App\Exam\ExamDeletion;
use App\Exam\ExamDuplicator;
use App\Exam\ExamImages;
use App\Exam\ExamLock;
use App\Exam\ExamSlugger;
use App\Exam\ExamStep;
use App\Exam\InvalidSubjectException;
use App\Exam\MultipleChoiceRule;
use App\Exam\QuestionType;
use App\Exam\SubjectMapper;
use App\Form\DeleteExamFormType;
use App\Form\ExamFormType;
use App\Form\GenerateCopiesFormType;
use App\Form\ImportFormType;
use App\Form\LayoutFormType;
use App\Form\ScanUploadFormType;
use App\Format\AmcTxtExporter;
use App\Format\ImportReport;
use App\Format\ImportResult;
use App\Format\SubjectFormat;
use App\Format\SubjectImporter;
use App\Format\TicklyText;
use App\Grading\CopyAnnotator;
use App\Grading\ExamGrades;
use App\Grading\ExamScoring;
use App\Grading\GradesCsv;
use App\Grading\ScoringPreview;
use App\Grading\StudentGrade;
use App\Identification\CopyIdentity;
use App\Identification\CopySheets;
use App\Identification\ExamIdentifier;
use App\Identification\IdentityMode;
use App\Print\CopyBuilder;
use App\Print\CopyGenerator;
use App\Print\CopyLayout;
use App\Print\PrintJobKind;
use App\Print\PrintJobs;
use App\Repository\ExamRepository;
use App\Repository\QuestionProposalRepository;
use App\Repository\ScanDepositRepository;
use App\Repository\ScanFileRepository;
use App\Repository\StudentListRepository;
use App\Retention\ScanRetention;
use App\Scan\ReadScanFile;
use App\Scan\ReviewCases;
use App\Scan\ScanReaderException;
use App\Scan\ScanStorage;
use App\Scan\ScanSummary;
use App\Storage\AccountStorage;
use App\Usage\UsageKind;
use App\Usage\UsageRecorder;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\ClickableInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Les épreuves d'un enseignant et les sept étapes d'une épreuve.
 *
 * Toutes les étapes fonctionnent sur l'épreuve enregistrée.
 */
#[Route('/epreuves')]
final class ExamController extends AbstractController
{
    /** Erreurs ou remarques d'import listées à l'écran ; le fichier annoté les donne toutes. */
    private const MAX_IMPORT_ERRORS = 15;
    /** Clé de session : texte du fichier choisi à la création, vérifié à l'ouverture de l'import. */
    private const PENDING_IMPORT = 'pending_import_';
    private const STALE_MESSAGE = 'Ce sujet a été modifié ailleurs (autre onglet ou autre appareil). Vos dernières modifications ne sont pas enregistrées : choisissez la version à garder.';

    public function __construct(
        private readonly ExamRepository $exams,
        private readonly EntityManagerInterface $entityManager,
        private readonly SubjectMapper $subjectMapper,
        private readonly ScoringPreview $scoringPreview,
        private readonly CopyGenerator $copies,
        private readonly ScanFileRepository $scanFiles,
        private readonly ScanStorage $scanStorage,
        private readonly MessageBusInterface $bus,
        private readonly ExamIdentifier $identifier,
        private readonly ExamLock $lock,
        private readonly ExamImages $images,
        private readonly PrintJobs $printJobs,
        private readonly UsageRecorder $usage,
        private readonly AccountStorage $accountStorage,
    ) {
    }

    #[Route('', name: 'app_exam_index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, ScanDepositRepository $deposits, QuestionProposalRepository $proposals): Response
    {
        $exams = $this->exams->findByOwner($user);
        $pending = [];
        $proposed = [];
        foreach ($proposals->ofOwner($user) as $proposal) {
            $proposed[(int) $proposal->getExam()->getId()][] = $proposal;
        }
        foreach ($exams as $exam) {
            $pending[(int) $exam->getId()] = $this->pending($exam);
        }

        return $this->render('exam/index.html.twig', [
            'exams' => $exams,
            // Ce qui attend l'enseignant, par épreuve : points à vérifier, copies à identifier
            'pending' => $pending,
            // Questions proposées par un assistant IA et pas encore relues, par épreuve
            'proposed' => $proposed,
            // Dépôt des scans depuis l'accueil, toutes épreuves confondues (ScanDepositController)
            'depositForm' => $this->createForm(ScanUploadFormType::class, options: ['action' => $this->generateUrl('app_deposit_index')]),
            'pendingPages' => $deposits->pendingCount($user),
        ]);
    }

    #[Route('/nouvelle', name: 'app_exam_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[CurrentUser] User $user, ExamSlugger $slugger): Response
    {
        $exam = new Exam($user);
        $form = $this->createForm(ExamFormType::class, $exam, ['with_editor_mode' => true, 'owner' => $user]);
        $form->handleRequest($request);

        // Sujet existant choisi à la création : lisible (UTF-8), il est vérifié à l'écran d'import
        $file = $form->isSubmitted() ? $form->get('subjectFile')->getData() : null;
        $subject = $file instanceof UploadedFile ? (string) file_get_contents($file->getPathname()) : null;
        if (null !== $subject && !mb_check_encoding($subject, 'UTF-8')) {
            $form->get('subjectFile')->addError(new FormError('Ce fichier n\'est pas un texte lisible (UTF-8). Enregistrez-le en texte UTF-8, puis réessayez.'));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $slugger->assign($exam);
            $this->entityManager->persist($exam);
            $this->entityManager->flush();
            $this->usage->record($user, UsageKind::ExamCreated);

            if (null !== $subject) {
                $request->getSession()->set(self::PENDING_IMPORT.$exam->getId(), $subject);
                $this->addFlash('ok', \sprintf('Épreuve « %s » créée. Vérifiez les questions lues dans votre fichier, puis importez-les.', $exam->getTitle()));

                return $this->redirectToRoute('app_exam_import', ['slug' => $exam->getSlug()], Response::HTTP_SEE_OTHER);
            }
            $this->addFlash('ok', \sprintf('Épreuve « %s » créée. Écrivez maintenant les questions.', $exam->getTitle()));

            $mode = $form->get('editorMode')->getData();

            return $this->redirectToRoute('app_exam_questions', [
                'slug' => $exam->getSlug(),
                'mode' => \is_string($mode) && 'form' !== $mode ? $mode : null,
            ], Response::HTTP_SEE_OTHER);
        }

        return $this->render('exam/new.html.twig', [
            'form' => $form,
            'modes' => ExamFormType::EDITOR_MODES,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{slug}/modifier', name: 'app_exam_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, #[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);
        $form = $this->createForm(ExamFormType::class, $exam, ['owner' => $user]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('ok', 'Épreuve enregistrée.');

            return $this->redirectToRoute($exam->currentStep()->route(), ['slug' => $exam->getSlug()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('exam/edit.html.twig', [
            'exam' => $exam,
            'form' => $form,
        ]);
    }

    /** Réutiliser l'épreuve : sujet, mise en page, barème et liste d'élèves, sans copies ni scans. */
    #[Route('/{slug}/dupliquer', name: 'app_exam_duplicate', methods: ['POST'])]
    public function duplicate(Request $request, #[CurrentUser] User $user, string $slug, ExamDuplicator $duplicator): Response
    {
        $exam = $this->find($user, $slug);
        if (!$this->isCsrfTokenValid('duplicate-exam-'.$exam->getId(), $request->request->getString('_token'))) {
            $this->addFlash('warn', 'La demande a expiré. Cliquez à nouveau sur « Dupliquer l\'épreuve ».');

            return $this->redirectToRoute('app_exam_edit', ['slug' => $slug], Response::HTTP_SEE_OTHER);
        }

        // Seules les images prennent de la place : un sujet sans image se duplique même quand l'espace est plein
        $imageBytes = $this->images->bytes($exam);
        if ($imageBytes > 0 && null !== $refusal = $this->accountStorage->refuse($user, $imageBytes)) {
            $this->addFlash('warn', $refusal);

            return $this->redirectToRoute('app_exam_edit', ['slug' => $slug], Response::HTTP_SEE_OTHER);
        }

        $copy = $duplicator->duplicate($exam);
        $this->entityManager->persist($copy);
        $this->entityManager->flush();
        $this->usage->record($user, UsageKind::ExamCreated);
        $this->images->copy($exam, $copy);
        $this->addFlash('ok', \sprintf('Épreuve dupliquée : « %s ». Changez son titre et sa date si besoin, puis générez les copies.', $copy->getTitle()));

        return $this->redirectToRoute('app_exam_edit', ['slug' => $copy->getSlug()], Response::HTTP_SEE_OTHER);
    }

    /** Retirer les copies générées pour modifier à nouveau le sujet ; refusé tant que des scans en dépendent. */
    #[Route('/{slug}/deverrouiller', name: 'app_exam_unlock', methods: ['POST'])]
    public function unlock(Request $request, #[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);
        if (!$this->isCsrfTokenValid('unlock-exam-'.$exam->getId(), $request->request->getString('_token'))) {
            $this->addFlash('warn', 'La demande a expiré. Recommencez le déverrouillage.');
        } elseif (!$this->lock->isLocked($exam)) {
            $this->addFlash('ok', 'Le sujet n\'est pas verrouillé : vous pouvez le modifier.');
        } elseif ($this->lock->isGenerating($exam)) {
            $this->addFlash('warn', 'Les copies sont en cours de génération : attendez la fin, à l\'étape Impression, avant de déverrouiller.');
        } elseif (!$this->lock->canUnlock($exam)) {
            $this->addFlash('warn', 'Des scans sont déposés pour cette épreuve : supprimez-les à l\'étape Scans avant de déverrouiller, ou dupliquez l\'épreuve.');
        } elseif ('1' !== $request->request->getString('understood')) {
            $this->addFlash('warn', 'Cochez « J\'ai compris » pour déverrouiller : les copies déjà imprimées ne serviront plus.');
        } else {
            $this->copies->discard($exam);
            $exam->touch();
            $this->entityManager->flush();
            $this->addFlash('ok', 'Sujet déverrouillé : les copies générées sont retirées. Générez-les à nouveau à l\'étape Impression après vos modifications.');
        }

        return $this->redirectToRoute('app_exam_questions', ['slug' => $slug], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{slug}/supprimer', name: 'app_exam_delete', methods: ['GET', 'POST'])]
    public function delete(Request $request, #[CurrentUser] User $user, string $slug, ExamDeletion $deletion): Response
    {
        // Seul le propriétaire trouve l'épreuve : 404 pour tout autre compte
        $exam = $this->find($user, $slug);

        $form = $this->createForm(DeleteExamFormType::class, options: ['exam_title' => $exam->getTitle()]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $title = $exam->getTitle();
            $deletion->delete($exam);
            $this->addFlash('ok', \sprintf('Épreuve « %s » supprimée, avec ses copies, scans et notes.', $title));

            return $this->redirectToRoute('app_exam_index', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('exam/delete.html.twig', [
            'exam' => $exam,
            'form' => $form,
            'summary' => $deletion->summary($exam),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{slug}/questions', name: 'app_exam_questions', methods: ['GET'])]
    public function questions(Request $request, #[CurrentUser] User $user, string $slug, QuestionProposalRepository $proposals): Response
    {
        $exam = $this->find($user, $slug);
        $mode = $request->query->getString('mode');
        $subject = $this->subjectMapper->toArray($exam);

        return $this->step($exam, ExamStep::Questions, [
            'lock' => $this->lock,
            'proposals' => $proposals->ofExam($exam),
            'subject' => $subject,
            'version' => SubjectMapper::version($subject),
            'images' => $this->images->names($exam),
            'mode' => \array_key_exists($mode, ExamFormType::EDITOR_MODES) ? $mode : 'form',
        ]);
    }

    /**
     * Enregistrement du sujet par l'éditeur (JSON). Le jeton CSRF arrive dans l'en-tête X-CSRF-Token.
     * « version » est celle du sujet chargé par l'éditeur : si le sujet enregistré a changé depuis, rien n'est
     * écrasé (409, code « stale »), l'enseignant choisit la version à garder.
     */
    #[Route('/{slug}/sujet', name: 'app_exam_subject_save', methods: ['PUT'], format: 'json')]
    public function saveSubject(Request $request, #[CurrentUser] User $user, string $slug): JsonResponse
    {
        $exam = $this->find($user, $slug);

        if (!$this->isCsrfTokenValid('subject-'.$exam->getId(), (string) $request->headers->get('X-CSRF-Token'))) {
            return $this->json(['error' => 'La session a expiré. Rechargez la page pour continuer : vos dernières modifications ne sont pas enregistrées.'], Response::HTTP_FORBIDDEN);
        }

        // Deux onglets peuvent enregistrer en même temps : l'épreuve est réservée le temps de comparer puis d'écrire
        $this->entityManager->beginTransaction();
        try {
            $this->entityManager->refresh($exam, LockMode::PESSIMISTIC_WRITE);
            $response = $this->storeSubject($request, $exam);
            $this->entityManager->commit();
        } catch (\Throwable $e) {
            $this->entityManager->rollback();

            throw $e;
        }

        return $response;
    }

    /** Vérifie puis enregistre le sujet reçu ; un refus n'écrit rien (pas de flush). */
    private function storeSubject(Request $request, Exam $exam): JsonResponse
    {
        $before = $this->subjectMapper->toArray($exam);
        try {
            $payload = json_decode($request->getContent(), true, 64, \JSON_THROW_ON_ERROR);
            $this->subjectMapper->replace($exam, \is_array($payload) ? ($payload['items'] ?? null) : null);
        } catch (\JsonException) {
            return $this->json(['error' => 'Le sujet reçu est illisible.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (InvalidSubjectException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Image sans texte alternatif ou introuvable : rien n'est enregistré
        $problems = $this->images->problems($exam);
        if ([] !== $problems) {
            return $this->json(['error' => $problems[0]], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $after = $this->subjectMapper->toArray($exam);
        $version = SubjectMapper::version($after);

        // Modifié ailleurs depuis le chargement ; sans conflit si les deux sujets sont identiques
        $current = SubjectMapper::version($before);
        if (\is_array($payload) && isset($payload['version']) && $payload['version'] !== $current && $version !== $current) {
            return $this->json(['error' => self::STALE_MESSAGE, 'code' => 'stale', 'version' => $current], Response::HTTP_CONFLICT);
        }

        // Copies générées : rien n'est enregistré (pas de flush) si le sujet imprimé change
        $violation = $this->lock->subjectViolation($exam, $before, $after, \is_array($payload) && true === ($payload['regrade'] ?? false));
        if (null !== $violation) {
            return $this->json(['error' => $violation['message'], 'code' => $violation['code']], Response::HTTP_CONFLICT);
        }

        if ([] !== $exam->getQuestions()) {
            $exam->completeStep(ExamStep::Questions);
        }
        // Sujet changé (épreuve non verrouillée) : les questions retirées des notes ne sont plus aux mêmes places
        if (ExamLock::printed($before) !== ExamLock::printed($after)) {
            $exam->setQuestionCountings([]);
        }
        $exam->touch();
        $this->entityManager->flush();

        return $this->json([
            'questions' => \count($exam->getQuestions()),
            'totalPoints' => $exam->getTotalPoints(),
            'version' => $version,
        ]);
    }

    /**
     * Import d'un sujet écrit ailleurs : format Tickly, AMC-TXT, LaTeX d'AMC ou GIFT. « Vérifier » montre ce qui
     * est reconnu sans rien enregistrer, le texte revenant dans le champ pour être corrigé sur place ;
     * « Importer » enregistre. Un fichier choisi à la création de l'épreuve arrive ici déjà vérifié.
     */
    #[Route('/{slug}/importer', name: 'app_exam_import', methods: ['GET', 'POST'])]
    public function import(Request $request, #[CurrentUser] User $user, string $slug, SubjectImporter $importer, TicklyText $tickly): Response
    {
        $exam = $this->find($user, $slug);
        $form = $this->createForm(ImportFormType::class, ImportFormType::data());
        $form->handleRequest($request);
        $rejected = null;
        $check = null;
        $pending = $request->hasSession() ? $request->getSession()->remove(self::PENDING_IMPORT.$exam->getId()) : null;

        if (\is_string($pending) && !$form->isSubmitted()) {
            // Fichier choisi à la création de l'épreuve : son texte est dans le champ, à corriger sur place si besoin
            $form = $this->createForm(ImportFormType::class, ImportFormType::data($pending, 'auto', 'replace'));
            $format = $importer->format($pending);
            [$check, $rejected] = $this->checkImport($exam, $importer->import($pending, $format), $format, $pending, 'replace', $form->get('source'), false, $tickly);
            if (null !== $check) {
                $form = $this->createForm(ImportFormType::class, ImportFormType::data(SubjectImporter::normalize($pending), $format->value, 'replace'));
            }
        } elseif ($form->isSubmitted() && $this->lock->isLocked($exam)) {
            $form->addError(new FormError(ExamLock::LOCKED_MESSAGE));
        } elseif ($form->isSubmitted() && $form->isValid()) {
            /** @var array{file: ?UploadedFile, source: string, format: string, placement: string} $data */
            $data = $form->getData();
            $fromFile = null !== $data['file'];
            $text = $fromFile ? (string) file_get_contents($data['file']->getPathname()) : $data['source'];

            if (!mb_check_encoding($text, 'UTF-8')) {
                $form->get('file')->addError(new FormError('Ce fichier n\'est pas un texte lisible (UTF-8). Enregistrez-le en texte UTF-8, puis réessayez.'));
            } else {
                $format = $importer->format($text, SubjectFormat::tryFrom($data['format']));
                $result = $importer->import($text, $format);
                // Les erreurs vont sous le champ qui a servi : le fichier envoyé, ou le texte collé
                [$check, $rejected] = $this->checkImport($exam, $result, $format, $text, $data['placement'], $form->get($fromFile ? 'file' : 'source'), $fromFile, $tickly);
                $save = $form->get('save');

                if (null !== $check && $save instanceof ClickableInterface && $save->isClicked()) {
                    try {
                        $this->saveImport($exam, $result, $data['placement']);

                        return $this->redirectToRoute('app_exam_questions', ['slug' => $slug], Response::HTTP_SEE_OTHER);
                    } catch (InvalidSubjectException $e) {
                        $check = null;
                        $form->get('source')->addError(new FormError($e->getMessage()));
                    }
                }
                if (null !== $check) {
                    // Vérification : le texte lu (même venu d'un fichier) revient dans le champ, avec le format reconnu
                    $form = $this->createForm(ImportFormType::class, ImportFormType::data(SubjectImporter::normalize($text), $format->value, $data['placement']));
                }
            }
        }

        $failed = null === $check && ($form->isSubmitted() || null !== $rejected || \count($form->getErrors(true)) > 0);

        return $this->render('exam/import.html.twig', [
            'exam' => $exam,
            'lock' => $this->lock,
            'form' => $form,
            'rejected' => $rejected,
            'check' => $check,
            'failed' => $failed,
        ], new Response(status: $failed ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * Contrôle d'un sujet lu : erreurs sous le champ qui a servi (rien n'est importé), ou ce qu'il faut
     * montrer à l'enseignant avant d'enregistrer (questions, points, remarques, réglages repris).
     *
     * @param FormInterface<mixed> $field champ qui a servi (fichier ou texte collé), qui reçoit les erreurs
     *
     * @return array{0: ?array<string, mixed>, 1: ?array<string, mixed>} vérification, ou import refusé
     */
    private function checkImport(Exam $exam, ImportResult $result, SubjectFormat $format, string $text, string $placement, FormInterface $field, bool $fromFile, TicklyText $tickly): array
    {
        $report = ImportReport::fromProblems($result, $this->subjectMapper->problems($result->items));
        if (0 === $result->questionCount()) {
            $field->addError(new FormError(\sprintf('Aucune question reconnue au format %s. Vérifiez le format choisi.', $format->label())));

            return [null, null];
        }
        if ([] !== $report->errors) {
            $count = \count($report->errors);
            $annotated = $report->isLocated() ? $report->annotate(SubjectImporter::normalize($text), $format->comment()) : null;
            foreach (\array_slice($report->errors, 0, self::MAX_IMPORT_ERRORS) as $error) {
                $field->addError(new FormError(ImportReport::describe($error['line'], $error['message'], $error['position'])));
            }
            if ($count > self::MAX_IMPORT_ERRORS) {
                $field->addError(new FormError(\sprintf('Et %d autres%s.', $count - self::MAX_IMPORT_ERRORS, null !== $annotated ? ' : voyez le texte annoté' : '')));
            }

            return [null, ['count' => $count, 'file' => $fromFile, 'annotated' => $annotated, 'filename' => 'sujet-annote.'.$format->extension()]];
        }

        $replace = 'replace' === $placement;
        $existing = \count($exam->getQuestions());
        // Réglages repris : décrits sur une copie des réglages, l'épreuve n'est pas touchée
        $settings = [] !== $result->settings && ($replace || $exam->getItems()->isEmpty()) ? $result->applySettings(clone $exam->getSettings()) : [];
        $remarks = [...array_map(static fn (array $note): string => ImportReport::describe($note['line'], $note['message']), $result->notes), ...$result->warnings];
        if ([] !== $result->settings && [] === $settings) {
            $remarks[] = 'Les réglages du fichier AMC (feuille réponse, mélange, numéro d\'élève) ne sont pas repris quand les questions s\'ajoutent à un sujet existant : vérifiez-les à l\'étape Mise en page et barème.';
        }

        return [[
            'format' => $format,
            'items' => $result->items,
            'questions' => $result->questionCount(),
            'points' => array_sum(array_map(static fn (array $item): float => 'q' === ($item['k'] ?? null) && is_numeric($item['p'] ?? null) ? (float) $item['p'] : 0.0, $result->items)),
            'remarks' => $remarks,
            'settings' => $settings,
            'scoring' => $result->scoring,
            'replace' => $replace,
            'existing' => $existing,
            'tickly' => SubjectFormat::Tickly === $format ? null : $tickly->serialize($result->items)."\n",
        ], null];
    }

    /**
     * Enregistre le sujet importé : questions, barèmes par défaut et réglages du fichier AMC.
     *
     * @throws InvalidSubjectException image citée sans être envoyée avec l'épreuve, ou sans texte alternatif
     */
    private function saveImport(Exam $exam, ImportResult $result, string $placement): void
    {
        $previous = $this->subjectMapper->toArray($exam);
        $replace = 'replace' === $placement;
        $this->subjectMapper->replace($exam, $replace ? $result->items : [...$previous, ...$result->items]);
        $problems = $this->images->problems($exam);
        if ([] !== $problems) {
            throw new InvalidSubjectException($problems[0]);
        }
        // Barèmes par défaut du fichier AMC, traduits : ceux de l'épreuve, s'ils sont libres ou si le sujet est remplacé
        $kept = [];
        $scoring = $exam->getScoring();
        if (isset($result->scoring['single']) && ($replace || '' === $scoring->singleStrategy)) {
            $scoring->singleStrategy = $kept[] = mb_substr($result->scoring['single'], 0, 500);
        }
        if (isset($result->scoring['multiple']) && ($replace || '' === $scoring->multipleStrategy)) {
            $scoring->multipleStrategy = $kept[] = mb_substr($result->scoring['multiple'], 0, 500);
        }
        // Réglages du fichier AMC (feuille réponse, mélange, numéro) : ceux de l'épreuve si le sujet est remplacé ou vide
        $settingsApplied = [] !== $result->settings && ($replace || [] === $previous) ? $result->applySettings($exam->getSettings()) : [];
        $exam->completeStep(ExamStep::Questions);
        $exam->setQuestionCountings([]);
        $exam->touch();
        $this->entityManager->flush();

        $plural = $result->questionCount() > 1 ? 's' : '';
        $this->addFlash('ok', \sprintf('%d question%s importée%s.', $result->questionCount(), $plural, $plural));
        if ([] !== $kept) {
            $this->addFlash('ok', 'Barème par défaut du fichier AMC traduit dans le barème détaillé de l\'épreuve : '.implode(' ; ', $kept).'.');
        }
        if ([] !== $settingsApplied) {
            $this->addFlash('ok', 'Réglages du fichier AMC repris : '.implode(', ', $settingsApplied).'. Modifiables à l\'étape Mise en page et barème.');
        }
        // Les remarques ont été lues à la vérification : un rappel suffit, elles restent dans le texte annoté
        $remarks = \count($result->notes) + \count($result->warnings);
        if ($remarks > 0) {
            $this->addFlash('warn', \sprintf('%d remarque%s signalée%2$s à la vérification : relisez le sujet dans l\'aperçu avant de générer les copies.', $remarks, $remarks > 1 ? 's' : ''));
        }
    }

    /** Le sujet au format texte Tickly, à garder ou à reprendre ailleurs. */
    #[Route('/{slug}/sujet.txt', name: 'app_exam_export_text', methods: ['GET'])]
    public function exportText(#[CurrentUser] User $user, string $slug, TicklyText $format): Response
    {
        $exam = $this->find($user, $slug);

        return new Response($format->serialize($this->subjectMapper->toArray($exam))."\n", Response::HTTP_OK, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $exam->getSlug().'.txt'),
        ]);
    }

    /** Le sujet au format AMC-TXT, barèmes compris, pour Auto Multiple Choice. */
    #[Route('/{slug}/sujet-amc.txt', name: 'app_exam_export_amc', methods: ['GET'])]
    public function exportAmc(#[CurrentUser] User $user, string $slug, AmcTxtExporter $exporter): Response
    {
        $exam = $this->find($user, $slug);

        return new Response($exporter->export($exam), Response::HTTP_OK, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $exam->getSlug().'-amc.txt'),
        ]);
    }

    #[Route('/{slug}/mise-en-page', name: 'app_exam_mise_en_page', methods: ['GET', 'POST'])]
    public function layout(Request $request, #[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);
        $locked = $this->lock->isLocked($exam);
        $regrade = $locked && $this->lock->hasScans($exam);
        $printed = ExamLock::printedSettings($exam);
        $graded = ExamLock::gradingSettings($exam);
        $form = $this->createForm(LayoutFormType::class, $exam, ['locked' => $locked, 'regrade' => $regrade]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $locked) {
            // Copies générées : la mise en page ne bouge plus ; le barème, oui (avec confirmation s'il y a des scans)
            if (ExamLock::printedSettings($exam) !== $printed) {
                $form->addError(new FormError(ExamLock::LOCKED_MESSAGE));
            } elseif ($regrade && ExamLock::gradingSettings($exam) !== $graded && true !== $form->get('regrade')->getData()) {
                $form->get('regrade')->addError(new FormError(ExamLock::REGRADE_MESSAGE));
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            if ([] !== $exam->getQuestions()) {
                $exam->completeStep(ExamStep::Layout);
            }
            $this->entityManager->flush();
            $this->addFlash('ok', 'Réglages enregistrés.');

            return $this->redirectToRoute('app_exam_mise_en_page', ['slug' => $slug], Response::HTTP_SEE_OTHER);
        }

        return $this->step($exam, ExamStep::Layout, [
            'lock' => $this->lock,
            'subject' => $this->subjectMapper->toArray($exam),
            'form' => $form,
            'previews' => $this->scoringPreview->of($exam),
            'scoringProblems' => (new ExamScoring($exam))->problems(),
        ]);
    }

    /**
     * Aperçu du barème avec les réglages en cours de saisie, sans les enregistrer (cadre Turbo de l'écran
     * « Mise en page et barème »).
     */
    #[Route('/{slug}/bareme/apercu', name: 'app_exam_scoring_preview', methods: ['GET'])]
    public function scoringPreview(Request $request, #[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);
        $scoring = clone $exam->getScoring();
        $scoring->multipleRule = MultipleChoiceRule::tryFrom($request->query->getString('regle')) ?? $scoring->multipleRule;
        $penalty = (float) str_replace(',', '.', $request->query->getString('penalite', (string) $scoring->singleWrongPenalty));
        $scoring->singleWrongPenalty = \in_array($penalty, [0.0, 0.25, 0.5], true) ? $penalty : $scoring->singleWrongPenalty;
        $scoring->singleStrategy = mb_substr($request->query->getString('unique', $scoring->singleStrategy), 0, 500);
        $scoring->multipleStrategy = mb_substr($request->query->getString('plusieurs', $scoring->multipleStrategy), 0, 500);

        return $this->render('exam/_scoring_preview.html.twig', [
            'exam' => $exam,
            'previews' => $this->scoringPreview->of($exam, $scoring),
            'scoringProblems' => (new ExamScoring($exam, $scoring))->problems(),
        ]);
    }

    /**
     * Aperçu du barème d'une question en cours d'édition (éditeur Vue) : q est la question au format
     * de l'éditeur, avec ss et sm, les barèmes de sa section. Rien n'est enregistré.
     */
    #[Route('/{slug}/bareme/apercu-question', name: 'app_exam_question_scoring_preview', methods: ['GET'])]
    public function questionScoringPreview(Request $request, #[CurrentUser] User $user, string $slug): JsonResponse
    {
        $exam = $this->find($user, $slug);
        try {
            $data = json_decode($request->query->getString('q'), true, 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $data = null;
        }
        if (!\is_array($data) || !\in_array($data['ty'] ?? null, ['u', 'm'], true)) {
            return $this->json(['error' => 'Question illisible.'], Response::HTTP_BAD_REQUEST);
        }

        $answers = \is_array($data['a'] ?? null) ? \array_slice(array_values($data['a']), 0, SubjectMapper::MAX_ANSWERS) : [];
        $item = [
            'k' => 'q',
            'ty' => $data['ty'],
            'p' => is_numeric($data['p'] ?? null) ? max(0.0, min(SubjectMapper::MAX_POINTS, (float) $data['p'])) : 1.0,
            'e' => '',
            's' => \is_string($data['s'] ?? null) ? $data['s'] : '',
            'a' => array_map(static fn (mixed $a): array => [
                't' => '',
                'ok' => \is_array($a) && true === ($a['ok'] ?? false),
                's' => \is_array($a) && \is_string($a['s'] ?? null) ? $a['s'] : '',
            ], $answers),
        ];
        $section = ['k' => 'sec', 't' => '', 'ss' => \is_string($data['ss'] ?? null) ? $data['ss'] : '', 'sm' => \is_string($data['sm'] ?? null) ? $data['sm'] : ''];

        $probe = new Exam($user, 'Aperçu');
        $probe->copySettingsFrom($exam);
        try {
            $this->subjectMapper->replace($probe, [$section, $item]);
        } catch (InvalidSubjectException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
        $question = $probe->getQuestions()[0];
        $scoring = new ExamScoring($probe);

        return $this->json([
            'preview' => $question->hasCorrectAnswer() && $question->getAnswers()->count() > 1 ? $this->scoringPreview->preview($question, $scoring->question($question)) : null,
            'problems' => array_map(static fn (string $p): string => (string) preg_replace('/^Question 1 : /', '', $p), $scoring->problems()),
        ]);
    }

    /**
     * Récapitulatif, puis génération de toutes les copies (le sujet est alors figé).
     * Le nombre de copies se choisit ici librement, sans liste d'élèves.
     *
     * La génération se fait en tâche de fond (PrintJobs) : la page suit son avancement et l'annonce.
     */
    #[Route('/{slug}/impression', name: 'app_exam_impression', methods: ['GET', 'POST'])]
    public function print(Request $request, #[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);
        $exam->getSettings()->copies ??= CopyBuilder::DEFAULT_COPIES;
        $copyCount = CopyBuilder::copyCount($exam); // avant la saisie, pour décrire les copies déjà générées
        $regenerate = $exam->isDone(ExamStep::Print);
        $form = $this->createForm(GenerateCopiesFormType::class, $exam, ['regenerate' => $regenerate]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Le nombre demandé part avec la demande : l'épreuve garde celui des copies existantes jusqu'à la fin
            $requested = (int) $exam->getSettings()->copies;
            $exam->getSettings()->copies = $copyCount;
            if ($this->printJobs->isGeneratingCopies($exam)) {
                $this->addFlash('warn', 'Les copies sont déjà en cours de génération : attendez la fin avant de les générer à nouveau.');

                return $this->redirectToRoute('app_exam_impression', ['slug' => $slug], Response::HTTP_SEE_OTHER);
            }
            if ([] === $exam->getQuestions()) {
                $this->addFlash('warn', 'Le sujet ne contient aucune question : écrivez-en au moins une avant de générer les copies.');

                return $this->redirectToRoute('app_exam_impression', ['slug' => $slug], Response::HTTP_SEE_OTHER);
            }
            if ([] !== Appendices::problems($exam)) {
                $this->addFlash('warn', 'Un renvoi vise une annexe qui n\'existe pas : corrigez-le à l\'étape Questions avant de générer les copies.');

                return $this->redirectToRoute('app_exam_impression', ['slug' => $slug], Response::HTTP_SEE_OTHER);
            }
            if (!$this->copies->isAvailable()) {
                // Le nombre choisi est gardé pour la prochaine fois
                $exam->getSettings()->copies = $requested;
                $this->entityManager->flush();
                $this->addFlash('warn', 'Typst n\'est pas installé sur ce serveur : les copies ne peuvent pas être générées. Lancez Tickly avec Docker Compose.');

                return $this->redirectToRoute('app_exam_impression', ['slug' => $slug], Response::HTTP_SEE_OTHER);
            }

            if (null !== $refusal = $this->accountStorage->refuse($user)) {
                $this->addFlash('warn', $refusal);

                return $this->redirectToRoute('app_exam_impression', ['slug' => $slug], Response::HTTP_SEE_OTHER);
            }

            $this->printJobs->requestCopies($exam, $requested);
            $this->addFlash('ok', \sprintf('Génération de %d copie%s demandée. Elle se poursuit même si vous quittez cette page.', $requested, $requested > 1 ? 's' : ''));

            return $this->redirectToRoute('app_exam_impression', ['slug' => $slug], Response::HTTP_SEE_OTHER);
        }

        $copiesJob = $this->printJobs->find($exam, PrintJobKind::Copies);
        $copiesReady = null !== $this->copies->storedPdf($exam);
        $answerKeyJob = $this->printJobs->find($exam, PrintJobKind::AnswerKey);
        $answerKeyReady = $copiesReady && null !== $this->copies->storedAnswerKey($exam);
        // Corrigé absent ou plus à jour (une bonne réponse a changé) : il se prépare de lui-même
        if ($copiesReady && !$answerKeyReady && null === $answerKeyJob && true !== $copiesJob?->isActive() && $this->copies->isAvailable()) {
            $this->printJobs->requestAnswerKey($exam);
            $answerKeyJob = $this->printJobs->find($exam, PrintJobKind::AnswerKey);
            $answerKeyReady = null !== $this->copies->storedAnswerKey($exam); // préparé aussitôt sans worker (tests)
        }

        $questions = $exam->getQuestions();
        // Numéros des questions à cocher sans bonne réponse : à signaler avant d'imprimer
        $withoutAnswer = [];
        foreach ($questions as $i => $question) {
            if (QuestionType::Open !== $question->getType() && !$question->hasCorrectAnswer()) {
                $withoutAnswer[] = $i + 1;
            }
        }

        return $this->step($exam, ExamStep::Print, [
            'form' => $form,
            'copyCount' => $copyCount,
            'copiesReady' => $copiesReady,
            'copiesJob' => $copiesJob,
            'answerKeyReady' => $answerKeyReady,
            'answerKeyJob' => $answerKeyReady ? null : $answerKeyJob,
            'typstAvailable' => $this->copies->isAvailable(),
            'questionCount' => \count($questions),
            'openCount' => \count(array_filter($questions, static fn (Question $q): bool => QuestionType::Open === $q->getType())),
            'withoutAnswer' => $withoutAnswer,
            'appendixProblems' => Appendices::problems($exam),
            'regenerate' => $regenerate,
            'scanFileCount' => $regenerate ? \count($this->scanFiles->findByExam($exam)) : 0,
        ], $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
    }

    /** Nouvel essai de préparation du corrigé, après un échec. */
    #[Route('/{slug}/impression/corrige', name: 'app_exam_answer_key_retry', methods: ['POST'])]
    public function retryAnswerKey(Request $request, #[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);
        if (!$this->isCsrfTokenValid('answer-key-'.$exam->getId(), $request->request->getString('_token'))) {
            $this->addFlash('warn', 'La demande a expiré. Cliquez à nouveau sur « Préparer le corrigé ».');
        } elseif (null === $this->copies->storedPdf($exam)) {
            $this->addFlash('warn', 'Les copies ne sont pas générées, ou le sujet a changé depuis : générez-les à nouveau, le corrigé suivra.');
        } elseif (true !== $this->printJobs->find($exam, PrintJobKind::AnswerKey)?->isActive()) {
            $this->printJobs->requestAnswerKey($exam);
        }

        return $this->redirectToRoute('app_exam_impression', ['slug' => $slug], Response::HTTP_SEE_OTHER);
    }

    /** Le PDF des copies générées, à imprimer. */
    #[Route('/{slug}/impression/copies.pdf', name: 'app_exam_copies_pdf', methods: ['GET'])]
    public function copiesPdf(#[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);
        $path = $this->copies->storedPdf($exam)
            ?? throw $this->createNotFoundException('Les copies ne sont pas générées, ou le sujet a changé depuis : générez-les à nouveau.');

        return (new BinaryFileResponse($path, headers: ['Content-Type' => 'application/pdf']))
            ->setContentDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, \sprintf('copies-%s.pdf', $exam->getSlug()));
    }

    /**
     * Le corrigé des copies générées : bonnes réponses du sujet et lettres attendues sur chaque copie.
     * Préparé en tâche de fond ; s'il n'est pas encore prêt, retour à l'étape Impression qui suit sa préparation.
     */
    #[Route('/{slug}/impression/corrige.pdf', name: 'app_exam_answer_key_pdf', methods: ['GET'])]
    public function answerKeyPdf(#[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);
        if (null === $this->copies->storedPdf($exam)) {
            throw $this->createNotFoundException('Les copies ne sont pas générées, ou le sujet a changé depuis : générez-les à nouveau.');
        }
        $path = $this->copies->storedAnswerKey($exam);
        if (null === $path) {
            $this->addFlash('info', 'Le corrigé est en préparation : le lien de téléchargement apparaît ici dès qu\'il est prêt.');

            return $this->redirectToRoute('app_exam_impression', ['slug' => $slug], Response::HTTP_SEE_OTHER);
        }

        return (new BinaryFileResponse($path, headers: ['Content-Type' => 'application/pdf']))
            ->setContentDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, \sprintf('corrige-%s.pdf', $exam->getSlug()));
    }

    /** La copie n° 1 telle qu'elle sera imprimée : pour vérifier avant de tout générer. */
    #[Route('/{slug}/impression/copie-exemple.pdf', name: 'app_exam_sample_copy', methods: ['GET'])]
    public function sampleCopy(#[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);
        if (!$this->copies->isAvailable()) {
            throw new ServiceUnavailableHttpException(null, 'Typst n\'est pas installé sur ce serveur : lancez Tickly avec Docker Compose.');
        }
        if ([] === $exam->getQuestions()) {
            throw $this->createNotFoundException('Le sujet ne contient aucune question.');
        }

        // La graine est fixée dès l'aperçu : la copie n° 1 générée ensuite sera la même
        $pdf = $this->copies->sample($exam);
        $this->entityManager->flush();

        return new Response($pdf, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, \sprintf('copie-1-%s.pdf', $exam->getSlug())),
        ]);
    }

    #[Route('/{slug}/scans', name: 'app_exam_scans', methods: ['GET', 'POST'])]
    public function scans(Request $request, #[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);
        $copiesReady = null !== $this->copies->storedLayout($exam);
        $form = $this->createForm(ScanUploadFormType::class);
        $form->handleRequest($request);

        if ($copiesReady && $form->isSubmitted() && $form->isValid()) {
            /** @var list<UploadedFile> $uploads */
            $uploads = $form->get('files')->getData();
            if (null !== $refusal = $this->accountStorage->refuse($user, array_sum(array_map(static fn (UploadedFile $f): int => (int) $f->getSize(), $uploads)))) {
                $form->get('files')->addError(new FormError($refusal));
            }
        }

        if ($copiesReady && $form->isSubmitted() && $form->isValid()) {
            /** @var list<UploadedFile> $uploads */
            $uploads = $form->get('files')->getData();
            $files = [];
            foreach ($uploads as $upload) {
                $files[] = $file = $this->scanStorage->store($exam, $upload);
                $this->entityManager->persist($file);
            }
            $this->entityManager->flush();
            foreach ($files as $file) {
                $this->bus->dispatch(new ReadScanFile((int) $file->getId()));
            }
            $this->addFlash('ok', 1 === \count($files) ? 'Fichier reçu : la lecture commence.' : \sprintf('%d fichiers reçus : la lecture commence.', \count($files)));

            return $this->redirectToRoute('app_exam_scans', ['slug' => $slug], Response::HTTP_SEE_OTHER);
        }

        $files = $this->scanFiles->findByExam($exam);
        $summary = ScanSummary::of($files, CopyLayout::fromFile($this->copies->storedLayout($exam))?->answerPages());
        // Élève de chaque copie incomplète, et élèves de la liste sans aucune copie, quand la liste d'élèves le dit déjà
        $students = [];
        $withoutCopy = null;
        if ($summary->copiesReceived > 0 && null !== $identified = $this->identifier->identify($exam)) {
            // Les élèves déclarés absents à l'identification ne sont plus attendus
            $withoutCopy = \count(array_diff_key($identified['identification']->withoutCopy, $exam->getAbsences()));
            foreach ($identified['identification']->copies as $copy => $identity) {
                if (null !== $identity->student && \in_array($identity->mode, [IdentityMode::Auto, IdentityMode::Manual], true)) {
                    $students[$copy] = $identity->student->getFullName();
                }
            }
        }

        return $this->step($exam, ExamStep::Scans, [
            'form' => $form,
            'copiesReady' => $copiesReady,
            'files' => $files,
            'summary' => $summary,
            'students' => $students,
            'withoutCopy' => $withoutCopy,
            'copyCount' => CopyBuilder::copyCount($exam),
            'nextErasure' => ScanRetention::nextErasure($files),
            // Fichier en attente depuis longtemps : le worker ou le service de lecture est peut-être arrêté
            'stalledBefore' => new \DateTimeImmutable('-2 minutes'),
        ], $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
    }

    #[Route('/{slug}/scans/{id<\d+>}/relire', name: 'app_exam_scan_retry', methods: ['POST'])]
    public function retryScan(Request $request, #[CurrentUser] User $user, string $slug, int $id): Response
    {
        $file = $this->scanFile($user, $slug, $id);
        if ($file->isErased()) {
            $this->addFlash('warn', \sprintf('« %s » a été effacé au bout de la durée de conservation : il ne peut plus être relu.', $file->getOriginalName()));
        } elseif ($this->isCsrfTokenValid('read-scan-'.$id, $request->request->getString('_token'))) {
            $file->requeue();
            $this->entityManager->flush();
            $this->bus->dispatch(new ReadScanFile($id));
            $this->addFlash('ok', \sprintf('Nouvelle lecture de « %s » demandée.', $file->getOriginalName()));
        } else {
            $this->addFlash('warn', 'La demande a expiré. Cliquez à nouveau sur « Relire ».');
        }

        return $this->redirectToRoute('app_exam_scans', ['slug' => $slug], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{slug}/scans/{id<\d+>}/supprimer', name: 'app_exam_scan_delete', methods: ['POST'])]
    public function deleteScan(Request $request, #[CurrentUser] User $user, string $slug, int $id): Response
    {
        $file = $this->scanFile($user, $slug, $id);
        if ($this->isCsrfTokenValid('delete-scan-'.$id, $request->request->getString('_token'))) {
            $this->scanStorage->remove($file);
            $this->entityManager->remove($file);
            $this->entityManager->flush();
            $this->addFlash('ok', \sprintf('Fichier « %s » supprimé, avec les pages lues.', $file->getOriginalName()));
        } else {
            $this->addFlash('warn', 'La demande a expiré. Cliquez à nouveau sur « Supprimer ».');
        }

        return $this->redirectToRoute('app_exam_scans', ['slug' => $slug], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{slug}/verification', name: 'app_exam_verification', methods: ['GET'])]
    public function verification(#[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);
        $files = $this->scanFiles->findByExam($exam);

        return $this->step($exam, ExamStep::Verification, [
            'cases' => $this->reviewCases($exam, $files),
            'pagesRead' => ScanSummary::of($files)->pagesRecognized,
        ]);
    }

    /**
     * Décision de l'enseignant sur un point à vérifier (JSON), envoyée par l'îlot VerificationQueue.
     * Le jeton CSRF arrive dans l'en-tête X-CSRF-Token.
     */
    #[Route('/{slug}/verification/decision', name: 'app_exam_verification_decide', methods: ['POST'])]
    public function decide(Request $request, #[CurrentUser] User $user, string $slug): JsonResponse
    {
        $exam = $this->find($user, $slug);
        if (!$this->isCsrfTokenValid('verification-'.$exam->getId(), (string) $request->headers->get('X-CSRF-Token'))) {
            return new JsonResponse(['error' => 'La page a expiré : rechargez-la, puis tranchez à nouveau.'], Response::HTTP_FORBIDDEN);
        }
        try {
            $payload = $request->toArray();
        } catch (JsonException) {
            return new JsonResponse(['error' => 'Requête illisible.'], Response::HTTP_BAD_REQUEST);
        }

        $cases = $this->reviewCases($exam, $this->scanFiles->findByExam($exam));
        $case = array_values(array_filter($cases, static fn (array $c): bool => $c['id'] === ($payload['case'] ?? null)))[0] ?? null;
        if (null === $case) {
            return new JsonResponse(['error' => 'Ce point à vérifier n\'existe plus : rechargez la page.'], Response::HTTP_NOT_FOUND);
        }
        $value = ReviewCases::validValue($case, $payload['value'] ?? null);
        if (null === $value) {
            return new JsonResponse(['error' => 'id' === $case['type']
                ? \sprintf('Le numéro d\'élève compte %d chiffres.', $case['digits'])
                : 'Décision non valable pour ce point.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $page = $this->entityManager->find(ScanPage::class, $case['pageId']);
        \assert($page instanceof ScanPage);
        $page->decide($case['key'], $value[0]);
        $pending = ReviewCases::pendingCount($this->reviewCases($exam, $this->scanFiles->findByExam($exam)));
        if (0 === $pending) {
            $exam->completeStep(ExamStep::Verification);
        }
        $this->entityManager->flush();

        return new JsonResponse(['pending' => $pending]);
    }

    /** Page scannée redressée, gardée pour la vérification : servie seulement à l'enseignant de l'épreuve. */
    #[Route('/{slug}/scans/pages/{id<\d+>}.png', name: 'app_exam_scan_page_image', methods: ['GET'])]
    public function scanPageImage(#[CurrentUser] User $user, string $slug, int $id): BinaryFileResponse
    {
        $exam = $this->find($user, $slug);
        $page = $this->entityManager->find(ScanPage::class, $id);
        $path = null !== $page && $page->getFile()->getExam() === $exam ? $this->scanStorage->imagePath($page) : null;
        if (null === $path) {
            throw $this->createNotFoundException('Image de la page introuvable.');
        }

        $response = new BinaryFileResponse($path, headers: ['Content-Type' => 'image/png']);
        $response->setPrivate();
        $response->setMaxAge(3600);

        return $response;
    }

    #[Route('/{slug}/identification', name: 'app_exam_identification', methods: ['GET'])]
    public function identification(Request $request, #[CurrentUser] User $user, string $slug, StudentListRepository $lists): Response
    {
        $exam = $this->find($user, $slug);
        $filter = $request->query->getString('filtre', 'tout');
        if (!\in_array($filter, ['tout', 'a-regler', 'main', 'sans-copie'], true)) {
            $filter = 'tout';
        }
        $result = $this->identifier->identify($exam);
        if (null === $result) {
            return $this->step($exam, ExamStep::Identification, [
                'identification' => null,
                'lists' => $lists->ownedBy($user)->getQuery()->getResult(),
                'copyCount' => \count(CopySheets::of($this->scanFiles->findByExam($exam))),
            ]);
        }

        $identification = $result['identification'];
        $visible = array_filter($identification->copies, static fn (CopyIdentity $c): bool => match ($filter) {
            'a-regler' => $c->mode->needsAction(),
            'main' => \in_array($c->mode, [IdentityMode::Manual, IdentityMode::Ignored], true),
            default => true,
        });

        return $this->step($exam, ExamStep::Identification, [
            'identification' => $identification,
            'sheets' => $result['sheets'],
            'filter' => $filter,
            'copies' => $visible,
            'absences' => $exam->getAbsences(),
            // Élèves dont le numéro n'a pas le nombre de chiffres imprimé sur les copies : jamais reconnus
            'otherDigits' => \count(array_filter(
                $exam->getStudentList()?->getStudents()->toArray() ?? [],
                static fn ($s): bool => null !== $s->getNumber() && \strlen($s->getNumber()) !== $exam->getSettings()->idDigits,
            )),
            'counts' => [
                'tout' => \count($identification->copies),
                'a-regler' => $identification->pendingCount(),
                'main' => $identification->count(IdentityMode::Manual, IdentityMode::Ignored),
                'sans-copie' => \count($identification->withoutCopy),
            ],
        ]);
    }

    #[Route('/{slug}/notes', name: 'app_exam_notes', methods: ['GET'])]
    public function grades(#[CurrentUser] User $user, string $slug, ExamGrades $grades): Response
    {
        $exam = $this->find($user, $slug);
        $sheet = $grades->of($exam);

        return $this->step($exam, ExamStep::Grades, [
            'sheet' => $sheet,
            'stats' => $sheet?->stats(),
            'copyCount' => \count(CopySheets::of($this->scanFiles->findByExam($exam))),
        ]);
    }

    /** Copie annotée d'un élève (PDF), ou toutes les copies à la suite, dans l'ordre de la liste. */
    #[Route('/{slug}/notes/copies/{copy<\d+>}.pdf', name: 'app_exam_annotated_copy', methods: ['GET'])]
    #[Route('/{slug}/notes/copies-annotees.pdf', name: 'app_exam_annotated_copies', methods: ['GET'])]
    public function annotatedCopies(#[CurrentUser] User $user, string $slug, ExamGrades $grades, CopyAnnotator $annotator, ?int $copy = null): Response
    {
        $exam = $this->find($user, $slug);
        $sheet = $grades->of($exam) ?? throw $this->createNotFoundException('Aucune liste d\'élèves rattachée à l\'épreuve.');
        $rows = array_values(array_filter($sheet->present(), static fn (StudentGrade $r): bool => null === $copy || $r->copy === $copy));
        $pagesByCopy = $grades->pagesByCopy($exam);
        $rows = array_values(array_filter($rows, static fn (StudentGrade $r): bool => $annotator->isAvailable($pagesByCopy[(int) $r->copy] ?? [])));
        if ([] === $rows) {
            throw $this->createNotFoundException('Pas de copie annotée : copie inconnue, ou scans effacés au bout de la durée de conservation.');
        }

        set_time_limit(600);
        $output = $this->scanStorage->temporaryPdf($exam);
        try {
            $annotator->write($exam, $sheet, $rows, $pagesByCopy, $output);
        } catch (ScanReaderException $e) {
            $this->addFlash('warn', 'Les copies annotées n\'ont pas pu être préparées. '.$e->getMessage());

            return $this->redirectToRoute('app_exam_notes', ['slug' => $slug], Response::HTTP_SEE_OTHER);
        }

        $name = null === $copy
            ? \sprintf('copies-annotees-%s.pdf', $exam->getSlug())
            : \sprintf('copie-%s-%s.pdf', $exam->getSlug(), (new AsciiSlugger('fr'))->slug($rows[0]->student->getLastName().' '.$rows[0]->student->getFirstName())->lower());
        $this->usage->record($user, UsageKind::AnnotatedCopies, \count($rows));
        $response = new BinaryFileResponse($output, headers: ['Content-Type' => 'application/pdf']);
        $response->setContentDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name);
        $response->setPrivate();
        $response->deleteFileAfterSend();

        return $response;
    }

    /** Notes au format CSV (point-virgule, UTF-8 avec BOM) : s'ouvre tel quel dans un tableur français. */
    #[Route('/{slug}/notes.csv', name: 'app_exam_notes_csv', methods: ['GET'])]
    public function gradesCsv(#[CurrentUser] User $user, string $slug, ExamGrades $grades): Response
    {
        $exam = $this->find($user, $slug);
        $sheet = $grades->of($exam) ?? throw $this->createNotFoundException('Aucune liste d\'élèves rattachée à l\'épreuve.');
        // Notes définitives exportées : l'épreuve est terminée
        if ($exam->isDone(ExamStep::Verification) && $exam->isDone(ExamStep::Identification) && !$exam->isFinished()) {
            $exam->completeStep(ExamStep::Grades);
            $this->entityManager->flush();
        }
        $this->usage->record($user, UsageKind::GradesExported);

        return new Response("\u{FEFF}".GradesCsv::of($sheet, $exam->isDone(ExamStep::Identification)), headers: [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, 'notes-'.$exam->getSlug().'.csv'),
        ]);
    }

    /**
     * @param list<ScanFile> $files
     *
     * @return list<array<string, mixed>>
     */
    private function reviewCases(Exam $exam, array $files): array
    {
        return ReviewCases::of($files, fn (ScanPage $page): ?string => null === $page->getImage() ? null
            : $this->generateUrl('app_exam_scan_page_image', ['slug' => $exam->getSlug(), 'id' => $page->getId()]));
    }

    /** @return array<string, int> pastilles de la ligne d'étapes : points à vérifier, copies à identifier */
    private function pending(Exam $exam): array
    {
        if (!$exam->isDone(ExamStep::Scans)) {
            return [];
        }
        $pending = [];
        if (!$exam->isDone(ExamStep::Verification)) {
            $pending['verification'] = ReviewCases::pendingCount($this->reviewCases($exam, $this->scanFiles->findByExam($exam)));
        }
        if (!$exam->isDone(ExamStep::Identification)) {
            $pending['identification'] = ($this->identifier->identify($exam)['identification'] ?? null)?->pendingCount() ?? 0;
        }

        return array_filter($pending);
    }

    private function scanFile(User $user, string $slug, int $id): ScanFile
    {
        $file = $this->scanFiles->find($id);
        if (null === $file || $file->getExam() !== $this->find($user, $slug)) {
            throw $this->createNotFoundException('Fichier de scans introuvable.');
        }

        return $file;
    }

    private function find(User $user, string $slug): Exam
    {
        return $this->exams->findOneByOwnerAndSlug($user, $slug)
            ?? throw $this->createNotFoundException(\sprintf('Épreuve « %s » introuvable.', $slug));
    }

    /** @param array<string, mixed> $parameters */
    private function step(Exam $exam, ExamStep $step, array $parameters = [], int $status = Response::HTTP_OK): Response
    {
        return $this->render(\sprintf('exam/step/%s.html.twig', $step->value), [
            'exam' => $exam,
            'step' => $step,
            'steps' => ExamStep::cases(),
            // Pastilles de la ligne d'étapes : points à vérifier qui restent
            'pending' => $this->pending($exam),
        ] + $parameters, new Response(status: $status));
    }
}
