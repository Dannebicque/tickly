<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

// Base de test neuve à chaque lancement, construite par les migrations (elles sont testées au passage).
if ('test' === $_SERVER['APP_ENV'] && !getenv('TICKLY_KEEP_TEST_DB')) {
    $console = escapeshellarg(\PHP_BINARY).' '.escapeshellarg(dirname(__DIR__).'/bin/console').' --env=test --no-interaction --quiet ';
    foreach (['doctrine:database:drop --force --if-exists', 'doctrine:database:create', 'doctrine:migrations:migrate'] as $command) {
        passthru($console.$command, $status);
        if (0 !== $status) {
            fwrite(\STDERR, "Échec de « {$command} » : la base de test (DATABASE_URL) est-elle joignable ?\n");
            exit($status);
        }
    }
}
