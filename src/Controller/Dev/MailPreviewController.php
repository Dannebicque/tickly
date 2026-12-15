<?php

declare(strict_types=1);

namespace App\Controller\Dev;

use App\Mail\MailEnvelopeSubscriber;
use App\Mail\MailIdentity;
use App\Mail\MailPreviews;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\BodyRendererInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Prévisualisation des e-mails, en développement seulement : chaque e-mail rendu comme à l'envoi
 * (styles incorporés), en HTML et en texte brut, avec des données d'exemple.
 * Le thème sombre suit celui du système ou du navigateur.
 */
#[Route('/dev/e-mails', env: ['dev', 'test'])]
final class MailPreviewController extends AbstractController
{
    public function __construct(
        private readonly MailPreviews $previews,
        private readonly MailIdentity $identity,
        private readonly BodyRendererInterface $renderer,
    ) {
    }

    #[Route('', name: 'app_dev_emails', methods: ['GET'])]
    public function index(): Response
    {
        $emails = [];
        foreach (MailPreviews::catalog() as $name => $description) {
            $email = $this->renderEmail($name);
            $emails[] = [
                'name' => $name,
                'description' => $description,
                'subject' => $email->getSubject(),
                'from' => implode(', ', array_map(static fn (Address $a): string => $a->toString(), $email->getFrom())),
                'replyTo' => implode(', ', array_map(static fn (Address $a): string => $a->toString(), $email->getReplyTo())),
                'category' => $email->getContext()['category'] ?? null,
            ];
        }

        return $this->render('dev/emails.html.twig', ['emails' => $emails, 'missing' => $this->identity->missing()]);
    }

    #[Route('/{name}', name: 'app_dev_email_html', requirements: ['name' => '[a-z_]+'], methods: ['GET'])]
    public function html(Request $request, string $name): Response
    {
        // L'e-mail tel quel, sans la barre de débogage de Symfony (injectée seulement en format html)
        $request->setRequestFormat('email');
        $email = $this->renderEmail($name);
        $html = (string) $email->getHtmlBody();
        // Les images jointes (cid:…) deviennent des données en ligne pour le navigateur
        foreach ($email->getAttachments() as $part) {
            if ($part->hasContentId()) {
                $html = str_replace('cid:'.$part->getContentId(), 'data:'.$part->getMediaType().'/'.$part->getMediaSubtype().';base64,'.base64_encode($part->getBody()), $html);
            }
        }

        return new Response($html, Response::HTTP_OK, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    #[Route('/{name}.txt', name: 'app_dev_email_text', requirements: ['name' => '[a-z_]+'], methods: ['GET'], priority: 1)]
    public function text(string $name): Response
    {
        return new Response((string) $this->renderEmail($name)->getTextBody(), Response::HTTP_OK, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    private function renderEmail(string $name): TemplatedEmail
    {
        if (!\array_key_exists($name, MailPreviews::catalog())) {
            throw $this->createNotFoundException();
        }
        $email = $this->previews->build($name);
        MailEnvelopeSubscriber::apply($email, $this->identity);
        $this->renderer->render($email);

        return $email;
    }
}
