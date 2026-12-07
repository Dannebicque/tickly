<?php

declare(strict_types=1);

namespace App\Controller;

use App\Retention\ScanRetention;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Accueil : la page vitrine pour un visiteur, ses épreuves pour un enseignant connecté.
 */
final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function __invoke(): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_exam_index');
        }

        return $this->render('home/index.html.twig', [
            'retentionMonths' => ScanRetention::MONTHS,
        ]);
    }
}
