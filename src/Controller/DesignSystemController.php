<?php

declare(strict_types=1);

namespace App\Controller;

use App\Demo\DemoData;
use App\Exam\ExamStep;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Catalogue vivant des jetons et composants (référence pour les contributions). */
final class DesignSystemController extends AbstractController
{
    #[Route('/design-system', name: 'app_design_system', methods: ['GET'])]
    public function index(DemoData $demo): Response
    {
        return $this->render('design_system/index.html.twig', [
            'demo_exam' => $demo->exam('derivation'),
            'demo_step' => ExamStep::Verification,
        ]);
    }
}
