<?php

declare(strict_types=1);

namespace App\Mail;

use App\Account\AccountExportDelivery;
use App\Account\EmailVerification;
use App\Account\PasswordReset;
use App\Account\Plan\AccessGrantMailer;
use App\Entity\AccessGrant;
use App\Entity\Exam;
use App\Entity\ScanDeposit;
use App\Entity\ScanFile;
use App\Entity\User;
use App\Retention\ScanPurger;
use App\Retention\ScanRetention;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;

/**
 * Tous les e-mails de Tickly avec des données d'exemple, construits par les mêmes méthodes
 * que les vrais envois : pour la prévisualisation (/dev/e-mails), l'envoi d'essai
 * (app:e-mails:essai) et les tests. Rien n'est enregistré en base.
 */
final readonly class MailPreviews
{
    public function __construct(
        private EmailVerification $emailVerification,
        private PasswordReset $passwordReset,
        private ScanPurger $scanPurger,
        private AccessGrantMailer $accessGrantMailer,
        private AccountExportDelivery $accountExport,
    ) {
    }

    /** @return array<string, string> nom => description, dans l'ordre d'affichage */
    public static function catalog(): array
    {
        return [
            'email_verification' => 'Confirmation de l\'adresse, à l\'inscription ou au changement d\'adresse',
            'password_reset' => 'Lien pour choisir un nouveau mot de passe',
            'retention_warning' => 'Avertissement avant l\'effacement des scans',
            'access_granted' => 'Accès complet offert par un administrateur',
            'access_granted_open' => 'Accès complet offert, sans échéance',
            'access_reminder' => 'Rappel avant la fin d\'un accès complet offert',
            'account_export' => 'Lien vers les données du compte, envoyé par un administrateur (RGPD)',
        ];
    }

    public function build(string $name, \DateTimeImmutable $now = new \DateTimeImmutable('2026-12-15 10:00')): TemplatedEmail
    {
        $teacher = self::teacher();
        $today = AccessGrant::today($now);

        return match ($name) {
            'email_verification' => $this->emailVerification->email($teacher),
            'password_reset' => $this->passwordReset->email($teacher, 'exemple-de-lien-a-usage-unique'),
            'retention_warning' => $this->retention($teacher, $now),
            'access_granted' => $this->accessGrantMailer->grantedEmail(new AccessGrant($teacher, 'admin@tickly.test', 'Collègue du lycée', $today->modify('+6 months'))),
            'access_granted_open' => $this->accessGrantMailer->grantedEmail(new AccessGrant($teacher, 'admin@tickly.test', 'Collègue du lycée')),
            'access_reminder' => $this->accessGrantMailer->reminderEmail(new AccessGrant($teacher, 'admin@tickly.test', 'Collègue du lycée', $today->modify(\sprintf('+%d days', AccessGrantMailer::REMINDER_DAYS)))),
            'account_export' => $this->accountExport->email($teacher, 'https://tickly.example/donnees/exemple-de-lien-signe', $now),
            default => throw new \InvalidArgumentException(\sprintf('E-mail inconnu : %s.', $name)),
        };
    }

    private function retention(User $teacher, \DateTimeImmutable $now): TemplatedEmail
    {
        $uploadedAt = $now->modify(\sprintf('-%d months', ScanRetention::MONTHS))->modify(\sprintf('+%d days', ScanRetention::WARNING_DAYS));
        $exam = (new Exam($teacher, 'Dérivation, contrôle 2'))->setSlug('derivation');
        $files = [self::uploaded(new ScanFile($exam, 'scan-1re-B.pdf', 'a.pdf'), $uploadedAt), self::uploaded(new ScanFile($exam, 'scan-1re-C.pdf', 'b.pdf'), $uploadedAt)];
        $deposit = self::uploaded(new ScanDeposit($teacher, 'paquet-du-lundi.pdf', 'c.pdf'), $uploadedAt->modify('+2 days'));

        return $this->scanPurger->warningEmail($teacher, $files, [$deposit], $now);
    }

    private static function teacher(): User
    {
        $teacher = (new User())->setEmail('claire.martin@exemple.fr')->setDisplayName('Claire Martin');
        // Le lien de confirmation porte l'identifiant du compte
        (new \ReflectionProperty(User::class, 'id'))->setValue($teacher, 42);

        return $teacher;
    }

    /**
     * @template T of ScanFile|ScanDeposit
     *
     * @param T $scan
     *
     * @return T
     */
    private static function uploaded(ScanFile|ScanDeposit $scan, \DateTimeImmutable $at): ScanFile|ScanDeposit
    {
        (new \ReflectionProperty($scan, 'uploadedAt'))->setValue($scan, $at);

        return $scan;
    }
}
