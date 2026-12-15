<?php

declare(strict_types=1);

namespace App\Controller;

use App\Account\AccountExport;
use App\Account\AccountExportDelivery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Lien reçu par e-mail vers les données d'un compte (envoi par un administrateur).
 *
 * Sans connexion : le compte a pu être supprimé entre-temps. Le lien est signé et vaut 7 jours.
 */
final class AccountExportController extends AbstractController
{
    #[Route('/donnees/{token}', name: 'app_account_export_download', requirements: ['token' => '[a-f0-9]{32}'], methods: ['GET'])]
    public function download(string $token, Request $request, UriSigner $signer, AccountExportDelivery $delivery): Response
    {
        $path = $signer->checkRequest($request) ? $delivery->path($token) : null;
        if (null === $path) {
            return $this->render('account/export_expired.html.twig', [
                'days' => AccountExportDelivery::LIFETIME_DAYS,
            ], new Response(status: Response::HTTP_GONE));
        }

        $response = new BinaryFileResponse($path, headers: ['Content-Type' => 'application/zip', 'X-Robots-Tag' => 'noindex'], public: false);
        $response->setContentDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, AccountExport::fileName(new \DateTimeImmutable('@'.(int) filemtime($path))));

        return $response;
    }
}
