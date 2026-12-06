<?php

declare(strict_types=1);

namespace App\Scan;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Lecteur Python (scanner/tickly_scanner) : par le service HTTP du conteneur « scanner »
 * si SCANNER_URL est renseignée (Docker Compose), sinon en ligne de commande avec
 * SCANNER_PYTHON (installation sans Docker, voir scanner/requirements.txt).
 */
final readonly class PythonScanReader implements ScanReader
{
    private const int TIMEOUT = 900;

    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire('%env(string:SCANNER_URL)%')]
        private string $url,
        #[Autowire('%env(string:SCANNER_PYTHON)%')]
        private string $python,
        #[Autowire('%kernel.project_dir%/scanner')]
        private string $scannerDir,
    ) {
    }

    public function read(string $layoutPath, int $seed, int $examId, string $file, ?string $imagesDir = null): array
    {
        return '' !== $this->url
            ? $this->overHttp($layoutPath, $seed, $examId, $file, $imagesDir)
            : $this->inProcess($layoutPath, $seed, $examId, $file, $imagesDir);
    }

    /** @return list<array<string, mixed>> */
    private function overHttp(string $layoutPath, int $seed, int $examId, string $file, ?string $imagesDir): array
    {
        try {
            $response = $this->httpClient->request('POST', rtrim($this->url, '/').'/read', [
                'json' => ['layout' => $layoutPath, 'seed' => $seed, 'exam' => $examId, 'files' => [$file], 'images' => $imagesDir],
                'timeout' => self::TIMEOUT,
                'max_duration' => self::TIMEOUT,
            ]);
            $status = $response->getStatusCode();
            $body = $response->toArray(false);
        } catch (HttpException $e) {
            throw ScanReaderException::unavailable('Vérifiez que le conteneur « scanner » est démarré.', $e);
        }

        if (422 === $status) {
            throw ScanReaderException::unreadable(\is_string($body['error'] ?? null) ? $body['error'] : 'Fichier illisible.');
        }
        if (200 !== $status) {
            throw ScanReaderException::unavailable(\sprintf('Réponse %d : %s', $status, \is_string($body['error'] ?? null) ? $body['error'] : ''));
        }

        return self::pages($body);
    }

    /** @return list<array<string, mixed>> */
    private function inProcess(string $layoutPath, int $seed, int $examId, string $file, ?string $imagesDir): array
    {
        $command = [$this->python, '-m', 'tickly_scanner', '--layout', $layoutPath, '--seed', (string) $seed, '--exam', (string) $examId];
        if (null !== $imagesDir) {
            array_push($command, '--images', $imagesDir);
        }
        $process = new Process(
            [...$command, $file],
            $this->scannerDir,
            timeout: self::TIMEOUT,
        );
        try {
            $process->run();
        } catch (\Throwable $e) {
            throw ScanReaderException::unavailable('Python est-il installé (SCANNER_PYTHON) ?', $e);
        }

        if (2 === $process->getExitCode()) {
            throw ScanReaderException::unreadable(trim($process->getErrorOutput()) ?: 'Fichier illisible.');
        }
        if (!$process->isSuccessful()) {
            throw ScanReaderException::unavailable(mb_substr(trim($process->getErrorOutput()), -500));
        }

        try {
            $body = json_decode($process->getOutput(), true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw ScanReaderException::unavailable('Réponse inattendue.', $e);
        }

        return self::pages(\is_array($body) ? $body : []);
    }

    /**
     * @param array<mixed> $body
     *
     * @return list<array<string, mixed>>
     */
    private static function pages(array $body): array
    {
        $pages = $body['pages'] ?? null;
        if (!\is_array($pages)) {
            throw ScanReaderException::unavailable('Réponse inattendue.');
        }

        /* @var list<array<string, mixed>> */
        return array_values(array_filter($pages, 'is_array'));
    }
}
