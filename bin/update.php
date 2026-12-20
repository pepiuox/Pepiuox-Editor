<?php

declare(strict_types=1);

/**
 * Actualizador CLI de PePiuoX Editor.
 *
 * Uso:
 *   php bin/update.php --status
 *   php bin/update.php --super-admin=admin --dry-run
 *   php bin/update.php --super-admin=admin --yes
 *   php bin/update.php --super-admin=admin --adopt --yes
 *
 * Debe ejecutarlo una persona con acceso al servidor que identifique a un
 * usuario activo con rol Super admin. Las migraciones de esquema usan
 * DB_ROOT_USER / DB_ROOT_PASSWORD (o DB_ADMIN_USER / DB_ADMIN_PASSWORD) del
 * entorno; nunca aplican migraciones descendentes ni descargan código.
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

use App\Core\Database;
use App\Services\UpdateService;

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
Actualizador CLI de PePiuoX Editor

Uso:
  php bin/update.php --status
  php bin/update.php --super-admin=USUARIO_O_CORREO --dry-run
  php bin/update.php --super-admin=USUARIO_O_CORREO --yes
  php bin/update.php --super-admin=USUARIO_O_CORREO --adopt --yes

Opciones:
  --super-admin=…   Usuario o correo de un Super admin activo (obligatorio para actualizar)
  --dry-run         Muestra qué haría sin escribir ni ejecutar SQL
  --yes             Confirma la actualización sin preguntar
  --adopt           Registra la versión actual como línea base SIN ejecutar migraciones
  --status          Estado de versiones y migraciones (solo lectura)
  --help            Esta ayuda

El código nuevo debe estar ya desplegado en el servidor. Este script solo
aplica las migraciones pendientes y registra la versión.

Para migraciones de esquema define DB_ROOT_USER/DB_ROOT_PASSWORD (o
DB_ADMIN_USER/DB_ADMIN_PASSWORD) en el entorno o en 01-TOOLS/mysql/.env.

TXT;
    exit(0);
}

try {
    $status = UpdateService::status();
} catch (Throwable $e) {
    fwrite(STDERR, 'No se pudo leer el estado: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

$printStatus = static function (array $status): void {
    echo 'Versión del código : ' . ($status['current_version'] ?? '—') . PHP_EOL;
    echo 'Versión registrada : ' . ($status['installed_version'] ?? 'sin registrar') . PHP_EOL;
    $pending = $status['pending_migrations'] ?? [];
    echo 'Migraciones pendientes: ' . count($pending) . ' de ' . (int) ($status['total_migrations'] ?? 0) . PHP_EOL;
    foreach ($pending as $id) {
        echo '  - ' . $id . PHP_EOL;
    }
    if (!empty($status['code_older'])) {
        echo 'AVISO: el código desplegado es anterior a la versión registrada.' . PHP_EOL;
    }
};

if ($hasFlag('--status')) {
    if (empty($status['ok'])) {
        fwrite(STDERR, (string) ($status['error'] ?? 'No se pudo leer el estado.') . PHP_EOL);
        exit(1);
    }
    $printStatus($status);
    echo 'Actualización disponible: ' . (!empty($status['update_available']) ? 'sí' : 'no') . PHP_EOL;
    exit(0);
}

if (empty($status['ok'])) {
    fwrite(STDERR, (string) ($status['error'] ?? 'No se pudo leer el estado.') . PHP_EOL);
    exit(1);
}

$who = trim((string) ($option('super-admin') ?? ''));
if ($who === '') {
    fwrite(STDERR, "Falta --super-admin=USUARIO_O_CORREO. Solo un Super admin puede ejecutar la actualización.\n");
    exit(2);
}

try {
    $actor = Database::fetch(
        'SELECT id, username, email, role, is_active FROM users WHERE username = ? OR email = ? LIMIT 1',
        [$who, $who]
    );
} catch (Throwable $e) {
    fwrite(STDERR, 'No se pudo consultar el usuario: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

if (!$actor || $actor['role'] !== 'Super admin' || (int) ($actor['is_active'] ?? 0) !== 1) {
    fwrite(STDERR, "Usuario no autorizado: «{$who}» no es un Super admin activo.\n");
    exit(1);
}

echo 'Operador autorizado: ' . $actor['username'] . ' <' . $actor['email'] . '> (Super admin)' . PHP_EOL;
$printStatus($status);

$adopt = $hasFlag('--adopt');
if ($hasFlag('--dry-run')) {
    echo PHP_EOL . 'Simulación: no se ha escrito nada.' . PHP_EOL;
    if ($adopt) {
        echo 'Se registraría la versión ' . $status['current_version'] . ' como línea base sin ejecutar SQL.' . PHP_EOL;
    } elseif (empty($status['update_available'])) {
        echo 'No hay cambios pendientes.' . PHP_EOL;
    } else {
        echo 'Se aplicarían ' . count($status['pending_migrations']) . ' migración(es) y se registraría la versión '
            . $status['current_version'] . '.' . PHP_EOL;
    }
    exit(0);
}

if (!$hasFlag('--yes')) {
    $interactive = function_exists('stream_isatty') ? @stream_isatty(STDIN) : false;
    if (!$interactive) {
        fwrite(STDERR, "Sin terminal interactiva hace falta --yes.\n");
        exit(2);
    }
    echo PHP_EOL . ($adopt
        ? '¿Registrar la versión actual como línea base sin ejecutar SQL? (s/N): '
        : '¿Aplicar la actualización ahora? (s/N): ');
    $answer = strtolower(trim((string) fgets(STDIN)));
    if (!in_array($answer, ['s', 'si', 'sí', 'y', 'yes'], true)) {
        echo "Cancelado.\n";
        exit(1);
    }
}

$result = UpdateService::update([
    'root' => $root,
    'adopt' => $adopt,
    'log' => static function (string $message): void {
        echo '  ' . $message . PHP_EOL;
    },
]);

if (!empty($result['ok'])) {
    echo PHP_EOL . '✔ ' . $result['message'] . PHP_EOL;
    foreach (($result['messages'] ?? []) as $line) {
        echo '  · ' . $line . PHP_EOL;
    }
    exit(0);
}

fwrite(STDERR, PHP_EOL . '✘ ' . ($result['message'] ?? 'No se pudo actualizar.') . PHP_EOL);
exit(1);
