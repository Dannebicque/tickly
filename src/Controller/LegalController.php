<?php

declare(strict_types=1);

namespace App\Controller;

use App\Retention\ScanRetention;
use App\Usage\UsageRetention;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Confidentialité et mentions légales, publiques. L'éditeur, le contact et l'hébergeur viennent des
 * variables TICKLY_* (App\Mail\MailIdentity) : chaque instance a les siens, une valeur absente est dite
 * « non renseignée ». TICKLY_PRIVACY_URL et TICKLY_LEGAL_URL font pointer les liens vers d'autres pages.
 */
final class LegalController extends AbstractController
{
    #[Route('/confidentialite', name: 'app_privacy', methods: ['GET'])]
    public function privacy(): Response
    {
        return $this->render('legal/privacy.html.twig', [
            'scanMonths' => ScanRetention::MONTHS,
            'warningDays' => ScanRetention::WARNING_DAYS,
            'usageMonths' => UsageRetention::MONTHS,
        ]);
    }

    #[Route('/mentions-legales', name: 'app_legal', methods: ['GET'])]
    public function legal(): Response
    {
        return $this->render('legal/legal.html.twig');
    }
}
