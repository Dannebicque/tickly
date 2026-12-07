<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exam\ExamStep;
use App\Form\ScanUploadFormType;
use App\Retention\ScanRetention;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Aide en ligne : le parcours d'une épreuve, étape par étape. Publique, pour la lire avant de créer un compte.
 */
final class HelpController extends AbstractController
{
    #[Route('/aide', name: 'app_help', methods: ['GET'])]
    public function __invoke(): Response
    {
        return $this->render('help/index.html.twig', [
            'steps' => ExamStep::cases(),
            'maxFiles' => ScanUploadFormType::MAX_FILES,
            'maxSize' => str_replace('M', ' Mo', ScanUploadFormType::MAX_SIZE),
            'retentionMonths' => ScanRetention::MONTHS,
            'warningDays' => ScanRetention::WARNING_DAYS,
        ]);
    }
}
