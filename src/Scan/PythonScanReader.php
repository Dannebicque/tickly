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

    public function read(string $layoutPath, int $seed, int $examId, string $file, ?string $imagesDir = null, ?array $forced = null): array
    {
        $command = ['tickly_scanner', '--layout', $layoutPath, '--seed', (string) $seed, '--exam', (string) $examId];
        if (null !== $imagesDir) {
            array_push($command, '--images', $imagesDir);
        }
        if (null !== $forced) {
            array_push($command, '--copy', (string) $forced['copy'], '--page', (string) $forced['page']);
        }
        $body = $this->call(
            '/read',
            ['layout' => $layoutPath, 'seed' => $seed, 'exam' => $examId, 'files' => [$file], 'images' => $imagesDir, 'forced' => $forced],
            [...$command, $file],
        );

        return self::pages($body);
    }

    public function sort(string $file, ?string $thumbsDir = null): array
    {
        $command = ['tickly_scanner.sort', 'sort'];
        if (null !== $thumbsDir) {
            array_push($command, '--thumbs', $thumbsDir);
        }

        return self::pages($this->call('/sort', ['file' => $file, 'thumbs' => $thumbsDir], [...$command, $file]));
    }

    public function split(array $pages, string $output): int
    {
        $body = $this->call(
            '/split',
            ['pages' => $pages, 'output' => $output],
            ['tickly_scanner.sort', 'split', '--output', $output, ...array_map(static fn (array $p): string => $p['file'].':'.$p['page'], $pages)],
        );
        if (!\is_int($body['pages'] ?? null)) {
            throw ScanReaderException::unavailable('Réponse inattendue.');
        }

        return $body['pages'];
    }

    public function annotate(array $pages, string $output): int
    {
        // En ligne de commande, les annotations passent par un fichier JSON
        $request = tempnam(sys_get_temp_dir(), 'tickly-annotate');
        file_put_contents($request, json_encode(['pages' => $pages, 'output' => $output], \JSON_THROW_ON_ERROR));
        try {
            $body = $this->call('/annotate', ['pages' => $pages, 'output' => $output], ['tickly_scanner.annotate', $request]);
        } finally {
            @unlink($request);
        }
        if (!\is_int($body['pages'] ?? null)) {
            throw ScanReaderException::unavailable('Réponse inattendue.');
        }

        return $body['pages'];
    }

    /**
     * Même travail par le service HTTP ou en ligne de commande ($command : module Python et arguments).
     *
     * @param array<string, mixed> $json
     * @param list<string>         $command
     *
     * @return array<mixed>
     */
    private function call(string $route, array $json, array $command): array
    {
        return '' !== $this->url ? $this->overHttp($route, $json) : $this->inProcess($command);
    }

    /**
     * @param array<string, mixed> $json
     *
     * @return array<mixed>
     */
    private function overHttp(string $route, array $json): array
    {
        try {
            $response = $this->httpClient->request('POST', rtrim($this->url, '/').$route, [
                'json' => $json,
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

        return $body;
    }

    /**
     * @param list<string> $command
     *
     * @return array<mixed>
     */
    private function inProcess(array $command): array
    {
        $process = new Process([$this->python, '-m', ...$command], $this->scannerDir, timeout: self::TIMEOUT);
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

        return \is_array($body) ? $body : [];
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
