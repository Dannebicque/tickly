<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\AccessGrant;
use App\Entity\AssistantAccess;
use App\Entity\Exam;
use App\Entity\StudentList;
use App\Entity\User;
use App\Exam\ExamImages;
use App\Exam\ExamStep;
use App\Exam\SubjectMapper;
use App\Format\TicklyText;
use App\Grading\ExamGrades;
use App\Grading\GradesCsv;
use App\Repository\AccessGrantRepository;
use App\Repository\AssistantAccessRepository;
use App\Repository\ExamRepository;
use App\Repository\StudentListRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Les données d'un compte dans une archive ZIP (RGPD : droit d'accès et portabilité).
 *
 * Ce que l'enseignant a saisi ou obtenu, dans des formats ouverts : le compte (JSON), chaque
 * épreuve (sujet au format texte Tickly, images, notes en CSV) et chaque liste d'élèves (CSV).
 * Les scans et les PDF ne sont pas repris : ils se téléchargent depuis chaque épreuve.
 */
final readonly class AccountExport
{
    public function __construct(
        private ExamRepository $exams,
        private StudentListRepository $lists,
        private AccessGrantRepository $grants,
        private AssistantAccessRepository $assistants,
        private SubjectMapper $subjectMapper,
        private TicklyText $text,
        private ExamImages $images,
        private ExamGrades $grades,
        private LoggerInterface $logger,
    ) {
    }

    /** Écrit l'archive à ce chemin. */
    public function write(User $user, string $path, \DateTimeImmutable $now = new \DateTimeImmutable()): void
    {
        $zip = new \ZipArchive();
        if (true !== $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE)) {
            throw new \RuntimeException(\sprintf('Archive impossible à créer : %s.', $path));
        }

        $exams = $this->exams->findBy(['owner' => $user], ['createdAt' => 'ASC']);
        $lists = $this->lists->findBy(['owner' => $user], ['createdAt' => 'ASC']);
        $examFolders = self::folders(array_map(static fn (Exam $e): string => $e->getSlug(), $exams));
        $listFiles = self::folders(array_map(static fn (StudentList $l): string => $l->getName(), $lists));

        $zip->addFromString('LISEZMOI.txt', $this->readme($user, $now));
        $zip->addFromString('compte.json', $this->account($user, $exams, $examFolders, $lists, $listFiles, $now));

        foreach ($exams as $i => $exam) {
            $folder = 'epreuves/'.$examFolders[$i];
            $zip->addFromString($folder.'/sujet.txt', $this->text->serialize($this->subjectMapper->toArray($exam))."\n");
            foreach ($this->images->names($exam) as $name) {
                $image = $this->images->path($exam, $name);
                if (null !== $image) {
                    $zip->addFile($image, $folder.'/images/'.$name);
                }
            }
            $notes = $this->notes($exam);
            if (null !== $notes) {
                $zip->addFromString($folder.'/notes.csv', "\u{FEFF}".$notes);
            }
        }

        foreach ($lists as $i => $list) {
            $rows = [['Nom', 'Prénom', 'Numéro']];
            foreach ($list->getStudents() as $student) {
                $rows[] = [$student->getLastName(), $student->getFirstName(), $student->getNumber() ?? ''];
            }
            $zip->addFromString('eleves/'.$listFiles[$i].'.csv', "\u{FEFF}".self::csv($rows));
        }

        if (!$zip->close()) {
            throw new \RuntimeException(\sprintf('Archive impossible à écrire : %s.', $path));
        }
    }

    /** Nom de fichier proposé au téléchargement. */
    public static function fileName(\DateTimeImmutable $now = new \DateTimeImmutable()): string
    {
        return 'tickly-mes-donnees-'.$now->format('Y-m-d').'.zip';
    }

    private function notes(Exam $exam): ?string
    {
        if (null === $exam->getStudentList()) {
            return null;
        }
        try {
            $sheet = $this->grades->of($exam);
        } catch (\Throwable $e) {
            // Une épreuve aux notes incalculables ne doit pas priver la personne du reste
            $this->logger->error('Notes non exportées pour l\'épreuve {id} : {error}', ['id' => $exam->getId(), 'error' => $e->getMessage()]);

            return null;
        }

        return null === $sheet ? null : GradesCsv::of($sheet, $exam->isDone(ExamStep::Identification));
    }

    /**
     * @param list<Exam>        $exams
     * @param list<string>      $examFolders
     * @param list<StudentList> $lists
     * @param list<string>      $listFiles
     */
    private function account(User $user, array $exams, array $examFolders, array $lists, array $listFiles, \DateTimeImmutable $now): string
    {
        $date = static fn (?\DateTimeInterface $d): ?string => $d?->format(\DATE_ATOM);
        $data = [
            'export' => ['date' => $date($now), 'format' => 1],
            'compte' => [
                'adresse' => $user->getEmail(),
                'nom' => $user->getDisplayName(),
                'adresseConfirmee' => $user->isEmailVerified(),
                'inscription' => $date($user->getCreatedAt()),
                'derniereConnexion' => $date($user->getLastLoginAt()),
                'suspendu' => $user->isSuspended() ? ['depuis' => $date($user->getSuspendedAt()), 'motif' => $user->getSuspensionReason()] : null,
            ],
            'accesOfferts' => array_map(static fn (AccessGrant $g): array => [
                'debut' => $date($g->getGrantedAt()),
                'fin' => $g->getExpiresOn()?->format('Y-m-d'),
                'retire' => $date($g->getRevokedAt()),
            ], $this->grants->findBy(['user' => $user], ['grantedAt' => 'ASC'])),
            'assistantsConnectes' => array_map(static fn (AssistantAccess $a): array => [
                'nom' => $a->getClient()->getName(),
                'depuis' => $date($a->getCreatedAt()),
                'derniereUtilisation' => $date($a->getLastUsedAt()),
            ], $this->assistants->activeOf($user)),
            'epreuves' => array_map(static fn (Exam $e, string $folder): array => [
                'titre' => $e->getTitle(),
                'date' => $e->getExamDate()?->format('Y-m-d'),
                'creee' => $date($e->getCreatedAt()),
                'modifiee' => $date($e->getUpdatedAt()),
                'copiesGenerees' => $date($e->getCopiesGeneratedAt()),
                'listeEleves' => $e->getStudentList()?->getName(),
                'dossier' => 'epreuves/'.$folder,
            ], $exams, $examFolders),
            'listesEleves' => array_map(static fn (StudentList $l, string $file): array => [
                'nom' => $l->getName(),
                'eleves' => $l->getStudents()->count(),
                'fichier' => 'eleves/'.$file.'.csv',
            ], $lists, $listFiles),
        ];

        return json_encode($data, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR)."\n";
    }

    private function readme(User $user, \DateTimeImmutable $now): string
    {
        return <<<TXT
            Données du compte Tickly de {$user->getDisplayName()} ({$user->getEmail()})
            Préparées le {$now->format('d/m/Y à H\hi')}.

            compte.json        Votre compte, vos accès offerts, vos assistants IA connectés,
                               la liste de vos épreuves et de vos listes d'élèves.
            epreuves/…/        Pour chaque épreuve : le sujet au format texte Tickly (sujet.txt, à importer
                               dans une nouvelle épreuve), ses images, et les notes (notes.csv) si une liste
                               d'élèves y est rattachée.
            eleves/…csv        Vos listes d'élèves : nom, prénom, numéro.

            Les fichiers CSV utilisent le point-virgule, comme l'attend un tableur réglé en français.
            Les scans et les PDF (copies, corrigés, copies annotées) ne sont pas dans cette archive :
            téléchargez-les depuis chaque épreuve tant que votre compte existe.

            TXT;
    }

    /**
     * Noms de dossiers ou de fichiers sûrs et uniques, dans l'ordre donné.
     *
     * @param list<string> $names
     *
     * @return list<string>
     */
    private static function folders(array $names): array
    {
        $slugger = new AsciiSlugger('fr');
        $used = [];
        $result = [];
        foreach ($names as $name) {
            $base = strtolower((string) $slugger->slug($name)) ?: 'sans-nom';
            $candidate = $base;
            for ($n = 2; isset($used[$candidate]); ++$n) {
                $candidate = $base.'-'.$n;
            }
            $used[$candidate] = true;
            $result[] = $candidate;
        }

        return $result;
    }

    /** @param list<list<string>> $rows */
    private static function csv(array $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        \assert(false !== $stream);
        foreach ($rows as $row) {
            // Une cellule qui commence par =, +, - ou @ serait lue comme une formule : on la neutralise
            fputcsv($stream, array_map(static fn (string $cell): string => '' !== $cell && \in_array($cell[0], ['=', '+', '-', '@'], true) ? "'".$cell : $cell, $row), ';', '"', '');
        }
        rewind($stream);

        return (string) stream_get_contents($stream);
    }
}
