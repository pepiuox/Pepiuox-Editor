<?php

declare(strict_types=1);

/**
 * Backup lógico de la base de datos por consola.
 *
 * Uso:
 *   php bin/db-backup.php
 *   php bin/db-backup.php --output=C:\copias --keep=14
 *   php bin/db-backup.php --json
 *
 * Genera storage/backups/db_AAAAMMDD_HHMMSS_xxxx.sql.gz. No necesita
 * mysqldump: usa PDO y la cuenta de la aplicación. Incluye tablas y datos;
 * vistas, triggers y rutinas solo si la cuenta tiene privilegios para leerlos
 * (si no, se listan como avisos).
 *
 * @package PePiuoX\Editor\Cli
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$_SERVER['SERVER_PORT'] ??= '80';
$_SERVER['HTTP_HOST'] ??= 'localhost';
$_SERVER['REQUEST_URI'] ??= '/';

$root = dirname(__DIR__);
require $root . '/config/env.php';
load_env_file($root . '/01-TOOLS/mysql/.env');
require $root . '/config/paths.php';

spl_autoload_register(static function (string $class) use ($root): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    $path = $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($path)) {
        require_once $path;
    }
});

use App\Services\DatabaseBackupService;

$args = array_slice($argv, 1);
$hasFlag = static fn (string $flag): bool => in_array($flag, $args, true);
$option = static function (string $name) use ($args): ?string {
    $prefix = '--' . $name . '=';
    foreach ($args as $arg) {
        if (str_starts_with($arg, $prefix)) {
            return substr($arg, strlen($prefix));
        }
    }
    return null;
};

if ($hasFlag('--help') || $hasFlag('-h')) {
    echo <<<TXT
Backup de la base de datos · PePiuoX Editor

Uso:
  php bin/db-backup.php [--output=DIRECTORIO] [--keep=N] [--json]

Opciones:
  --output=DIR   Directorio de salida (por defecto storage/backups/)
  --keep=N       Conserva solo los N backups db_*.sql.gz más recientes de ese directorio
  --json         Salida máquina-legible con metadatos y avisos
  --help         Esta ayuda

El volcado es portable: CREATE TABLE + INSERT + vistas/triggers/rutinas si la
cuenta MySQL puede leerlos. Se escribe primero en .tmp y se renombra al final.

TXT;
    exit(0);
}

$output = $option('output');
if ($output === null || trim($output) === '') {
    $outputDir = $root . '/storage/backups';
} else {
    $output = trim($output);
    $isAbsolute = str_starts_with($output, '/') || str_starts_with($output, '\\') || (bool) preg_match('/^[A-Za-z]:[\\\\\\/]/', $output);
    $outputDir = $isAbsolute ? $output : $root . '/' . ltrim($output, '/\\');
}

$keep = $option('keep');
if ($keep !== null && (!ctype_digit($keep) || (int) $keep < 1)) {
    fwrite(STDERR, "--keep necesita un entero mayor que 0.\n");
    exit(2);
}

try {
    $result = DatabaseBackupService::create(null, $outputDir);

    if ($keep !== null) {
        $all = glob(rtrim($outputDir, '/\\') . '/db_*.sql.gz') ?: [];
        usort($all, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));
        foreach (array_slice($all, (int) $keep) as $old) {
            if ($old !== $result['path']) {
                @unlink($old);
            }
        }
    }

    if ($hasFlag('--json')) {
        echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    } else {
        echo '✔ Backup de base de datos creado' . PHP_EOL;
        echo '  Archivo : ' . $result['path'] . PHP_EOL;
        echo '  Tamaño  : ' . number_format($result['size'] / 1024, 1, ',', '.') . ' KB' . PHP_EOL;
        echo '  Tablas  : ' . $result['tables'] . ' · Filas: ' . $result['rows'] . PHP_EOL;
        echo '  Vistas  : ' . $result['views'] . ' · Triggers: ' . $result['triggers'] . ' · Rutinas: ' . $result['routines'] . PHP_EOL;
        echo '  SHA-256 : ' . $result['sha256'] . PHP_EOL;
        foreach ($result['warnings'] as $warning) {
            echo '  Aviso   : ' . $warning . PHP_EOL;
        }
    }
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, '✘ No se pudo crear el backup: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
