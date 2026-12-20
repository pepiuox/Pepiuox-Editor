<?php

declare(strict_types=1);

/**
 * Instalador CLI de PePiuoX Editor.
 *
 * Uso:
 *   php bin/install.php
 *   php bin/install.php --db-host=127.0.0.1 --db-name=mi_base --db-user=mi_usuario \
 *       --site-url=https://mi-dominio.com --admin-user=admin --admin-email=admin@mi-dominio.com --yes
 *
 * Las contraseñas se piden de forma interactiva o se leen de variables de
 * entorno (DB_PASSWORD, INSTALL_ADMIN_PASSWORD). También se aceptan --db-pass y
 * --admin-pass por comodidad, pero quedan visibles en el listado de procesos.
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

use App\Services\InstallerService;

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
Instalador CLI de PePiuoX Editor

Opciones:
  --db-host=HOST        Servidor MySQL (por defecto DB_HOST o 127.0.0.1)
  --db-port=PUERTO      Puerto MySQL (por defecto DB_PORT o 3306)
  --db-name=NOMBRE      Base de datos (se crea si no existe)
  --db-user=USUARIO     Usuario MySQL con permisos de creación/escritura
  --db-pass=CLAVE       Contraseña MySQL (mejor variable DB_PASSWORD)
  --site-url=URL        URL pública, p. ej. https://mi-dominio.com
  --admin-user=USUARIO  Usuario del primer Super admin
  --admin-email=CORREO  Correo del primer Super admin
  --admin-pass=CLAVE    Contraseña del Super admin (mínimo 12; mejor INSTALL_ADMIN_PASSWORD)
  --yes                 No pedir confirmación
  --status              Mostrar si está instalada y los requisitos
  --help                Esta ayuda

Si faltan datos y la terminal es interactiva, se preguntan. La contraseña se
oculta al escribirla (en Unix). Sin --yes se muestra un resumen y se confirma.

TXT;
    exit(0);
}

if ($hasFlag('--status')) {
    echo 'Instalada: ' . (InstallerService::isInstalled($root) ? 'sí' : 'no') . PHP_EOL;
    $marker = InstallerService::marker($root);
    if ($marker !== []) {
        echo 'Registro: ' . json_encode($marker, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    }
    $problems = InstallerService::requirements($root);
    echo $problems === [] ? "Requisitos: OK\n" : "Requisitos pendientes:\n - " . implode("\n - ", $problems) . "\n";
    exit($problems === [] ? 0 : 1);
}

if (InstallerService::isInstalled($root)) {
    fwrite(STDERR, "La plataforma ya está instalada (storage/.installed existe). Para actualizar usa: php bin/update.php --help\n");
    exit(1);
}

$interactive = function_exists('stream_isatty') ? @stream_isatty(STDIN) : true;
$prompt = static function (string $label, string $default = '') use ($interactive): string {
    if (!$interactive) {
        return $default;
    }
    $suffix = $default !== '' ? ' [' . $default . ']' : '';
    echo $label . $suffix . ': ';
    $line = fgets(STDIN);
    $value = $line === false ? '' : trim($line);
    return $value === '' ? $default : $value;
};
$promptHidden = static function (string $label) use ($interactive): string {
    if (!$interactive) {
        return '';
    }
    echo $label . ': ';
    $isWindows = DIRECTORY_SEPARATOR === '\\';
    if (!$isWindows && function_exists('shell_exec')) {
        @shell_exec('stty -echo');
        $line = fgets(STDIN);
        @shell_exec('stty echo');
        echo PHP_EOL;
        return $line === false ? '' : trim($line);
    }
    $line = fgets(STDIN);
    return $line === false ? '' : trim($line);
};

$input = [
    'db_host' => $option('db-host') ?? (string) env('DB_HOST', '127.0.0.1'),
    'db_port' => $option('db-port') ?? (string) env('DB_PORT', '3306'),
    'db_name' => $option('db-name') ?? (string) env('DB_NAME', ''),
    'db_user' => $option('db-user') ?? (string) env('DB_USER', ''),
    'db_pass' => $option('db-pass') ?? (string) env('DB_PASSWORD', ''),
    'site_url' => $option('site-url') ?? (string) env('APP_URL', 'http://localhost'),
    'admin_user' => $option('admin-user') ?? '',
    'admin_email' => $option('admin-email') ?? '',
    'admin_pass' => $option('admin-pass') ?? (string) env('INSTALL_ADMIN_PASSWORD', ''),
];

if ($interactive) {
    $input['db_host'] = $prompt('Servidor MySQL', $input['db_host']);
    $input['db_port'] = $prompt('Puerto MySQL', $input['db_port']);
    $input['db_name'] = $prompt('Nombre de la base de datos', $input['db_name']);
    $input['db_user'] = $prompt('Usuario MySQL', $input['db_user']);
    if ($input['db_pass'] === '') {
        $input['db_pass'] = $promptHidden('Contraseña MySQL');
    }
    $input['site_url'] = $prompt('URL pública (https://…)', $input['site_url']);
    $input['admin_user'] = $prompt('Usuario del Super admin', $input['admin_user']);
    $input['admin_email'] = $prompt('Correo del Super admin', $input['admin_email']);
    if ($input['admin_pass'] === '') {
        $input['admin_pass'] = $promptHidden('Contraseña del Super admin (mínimo 12)');
    }
}

$problems = InstallerService::requirements($root);
if ($problems !== []) {
    fwrite(STDERR, "No se puede instalar todavía:\n - " . implode("\n - ", $problems) . "\n");
    exit(1);
}

echo 'Instalación: base «' . $input['db_name'] . '» en ' . $input['db_host'] . ':' . $input['db_port'] . PHP_EOL;
echo 'URL pública: ' . $input['site_url'] . PHP_EOL;
echo 'Super admin: ' . $input['admin_user'] . ' <' . $input['admin_email'] . '>' . PHP_EOL;
if (!$hasFlag('--yes')) {
    if (!$interactive) {
        fwrite(STDERR, "Sin terminal interactiva hace falta --yes.\n");
        exit(2);
    }
    $answer = strtolower($prompt('¿Instalar ahora? (s/N)', 'n'));
    if (!in_array($answer, ['s', 'si', 'sí', 'y', 'yes'], true)) {
        echo "Cancelado.\n";
        exit(1);
    }
}

$result = InstallerService::install($input, $root, static function (string $message): void {
    echo '  ' . $message . PHP_EOL;
});

if (!empty($result['ok'])) {
    echo PHP_EOL . '✔ ' . $result['message'] . PHP_EOL;
    echo '  Tablas: ' . (int) $result['tables'] . ' · versión registrada: ' . $result['version'] . PHP_EOL;
    echo '  Super admin creado: ' . (!empty($result['admin_created']) ? 'sí' : 'no (ya existía)') . PHP_EOL;
    echo '  Entra en ' . rtrim($input['site_url'], '/') . '/login' . PHP_EOL;
    exit(0);
}

fwrite(STDERR, "✘ " . implode(' ', $result['errors'] ?? ['No se pudo instalar.']) . PHP_EOL);
if (!empty($result['detail'])) {
    fwrite(STDERR, 'Detalle: ' . $result['detail'] . PHP_EOL);
}
exit(1);
