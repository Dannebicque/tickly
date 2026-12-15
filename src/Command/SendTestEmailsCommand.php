<?php

declare(strict_types=1);

namespace App\Command;

use App\Mail\MailPreviews;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Envoie un exemplaire de chaque e-mail (données d'exemple) à une adresse, pour les voir dans
 * de vraies messageries : Mailpit en développement, Gmail, Outlook ou Apple Mail.
 */
#[AsCommand(name: 'app:e-mails:essai', description: 'Envoie un exemplaire de chaque e-mail à une adresse, pour les relire')]
final readonly class SendTestEmailsCommand
{
    public function __construct(private MailPreviews $previews, private MailerInterface $mailer)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Adresse qui reçoit les exemplaires')]
        string $adresse,
        #[Option('Un seul e-mail, par son nom (password_reset…)')]
        ?string $seul = null,
    ): int {
        $names = null === $seul ? array_keys(MailPreviews::catalog()) : [$seul];
        foreach ($names as $name) {
            if (!\array_key_exists($name, MailPreviews::catalog())) {
                $io->error(\sprintf('E-mail inconnu : %s. Noms possibles : %s.', $name, implode(', ', array_keys(MailPreviews::catalog()))));

                return Command::FAILURE;
            }
            $email = $this->previews->build($name)->to(new Address($adresse));
            $email->subject('[Essai] '.$email->getSubject());
            $this->mailer->send($email);
            $io->writeln(\sprintf('Envoyé : %s', $email->getSubject()));
        }
        $io->success(\sprintf('%d e-mail(s) envoyé(s) à %s.', \count($names), $adresse));

        return Command::SUCCESS;
    }
}
