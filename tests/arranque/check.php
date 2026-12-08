<?php

declare(strict_types=1);

/**
 * Comprobaciones del arranque: contenedor de servicios y clave de cifrado.
 *
 *   php tests/arranque/check.php
 *
 * Cubre los dos fallos que tenía `app/bootstrap.php` y el que tenía
 * `App\Core\Security`:
 *
 *   1. `new Security()` sin el `Database` que exige su constructor: el servicio
 *      quedaba en null en todas las peticiones y, en cascada, también
 *      `FileManagerService`, que lo necesita.
 *   2. `UserService`, una clase que no existe, registrada como servicio.
 *   3. La clave de cifrado se generaba de nuevo en cada instancia, así que lo
 *      cifrado en una petición no se podía descifrar en la siguiente.
 *
 * Necesita MySQL: el contenedor construye servicios que se conectan. Como el
 * resto de suites del proyecto, no usa servidor web.
 *
 * @package Tests
 */

$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['HTTP_HOST']   ??= 'localhost';
$_SERVER['SERVER_PORT'] ??= '80';

require __DIR__ . '/../../config/paths.php';

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $path = APP_PATH . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($path)) {
            require_once $path;
        }
    }
});

require_once APP_PATH . '/Helpers/functions.php';
require_once APP_PATH . '/bootstrap.php';

$fallos = 0;
$total  = 0;

function comprobar(string $descripcion, bool $ok, string $detalle = ''): void
{
    global $fallos, $total;
    $total++;
    if ($ok) {
        echo "  OK    {$descripcion}\n";
        return;
    }
    $fallos++;
    echo "  FALLO {$descripcion}" . ($detalle !== '' ? " -> {$detalle}" : '') . "\n";
}

// ═══════════════════════════════════════════════════════════════════
// 1. El contenedor construye todos los servicios
// ═══════════════════════════════════════════════════════════════════
echo "== 1. Contenedor de servicios ==\n";

$servicios = buildServiceContainer();

$nulos = [];
foreach ($servicios as $nombre => $servicio) {
    if ($servicio === null) {
        $nulos[] = $nombre;
    }
}

comprobar('ningún servicio queda en null', $nulos === [], 'nulos: ' . implode(', ', $nulos));
comprobar('security se construye', ($servicios['security'] ?? null) instanceof App\Core\Security);
comprobar('fileManager se construye', ($servicios['fileManager'] ?? null) instanceof App\Services\FileManagerService);
comprobar(
    'fileManager recibió el servicio de seguridad',
    ($servicios['fileManager'] ?? null) instanceof App\Services\FileManagerService
        && (new ReflectionObject($servicios['fileManager']))->hasProperty('security')
);

// ═══════════════════════════════════════════════════════════════════
// 2. No vuelve el fantasma `UserService`
// ═══════════════════════════════════════════════════════════════════
echo "\n== 2. Servicios declarados que no existen ==\n";

comprobar('UserService no está en el contenedor', !array_key_exists('userService', $servicios));
comprobar(
    'app/bootstrap.php no instancia clases inexistentes de App\\Services',
    !str_contains((string) file_get_contents(APP_PATH . '/bootstrap.php'), 'new UserService')
);

// ═══════════════════════════════════════════════════════════════════
// 3. `Security` exige el Database en su constructor
// ═══════════════════════════════════════════════════════════════════
echo "\n== 3. Firma del constructor de Security ==\n";

$bootstrap = (string) file_get_contents(APP_PATH . '/bootstrap.php');
comprobar(
    'ninguna llamada `new Security()` sin argumentos',
    !preg_match('/new\s+Security\s*\(\s*\)/', $bootstrap),
    'queda una llamada sin Database'
);

// ═══════════════════════════════════════════════════════════════════
// 4. Clave de cifrado: estable y obligatoria cuando se cifra
// ═══════════════════════════════════════════════════════════════════
echo "\n== 4. Clave de cifrado ==\n";

comprobar('la configuración declara app_key', array_key_exists('app_key', appConfig()));

$db = new App\Core\Database();

// Sin clave: cifrar debe fallar explicando qué falta, no inventar una.
$sinClave = new App\Core\Security($db, '');

$lanzo = false;
try {
    $sinClave->encrypt('dato');
} catch (\RuntimeException $e) {
    $lanzo = str_contains($e->getMessage(), 'APP_KEY');
}
comprobar('sin APP_KEY, encrypt() lanza RuntimeException que nombra APP_KEY', $lanzo);

$lanzo = false;
try {
    $sinClave->generateSignature('dato');
} catch (\RuntimeException $e) {
    $lanzo = true;
}
comprobar('sin APP_KEY, firmar lanza RuntimeException', $lanzo);

// Clave mal formada: error de formato, no un fallo de openssl más adelante.
$lanzo = false;
try {
    new App\Core\Security($db, 'no-es-hexadecimal');
} catch (\InvalidArgumentException $e) {
    $lanzo = true;
}
comprobar('una clave con formato inválido se rechaza al construir', $lanzo);

// Dos instancias con la misma clave = dos peticiones distintas.
$clave = bin2hex(random_bytes(32));
$peticion1 = new App\Core\Security($db, $clave);
$peticion2 = new App\Core\Security($db, $clave);

$texto    = 'secreto-' . bin2hex(random_bytes(4));
$cifrado  = $peticion1->encrypt($texto);
$firma    = $peticion1->generateSignature($texto);
$hash     = $peticion1->hash($texto);

comprobar('lo cifrado en una petición se descifra en la siguiente', $peticion2->decrypt($cifrado) === $texto);
comprobar('la firma de una petición valida en la siguiente', $peticion2->verifySignature($texto, $firma));
comprobar('el hash de una petición valida en la siguiente', $peticion2->verifyHash($texto, $hash));
comprobar('una firma manipulada se rechaza', !$peticion2->verifySignature($texto . 'x', $firma));
comprobar('un texto distinto no descifra', $peticion2->decrypt($peticion1->encrypt('otro')) === 'otro');

// La clave que realmente usa la aplicación (vacía en este entorno).
echo '  info  APP_KEY configurada en el entorno: '
    . ((string) (appConfig()['app_key'] ?? '') === '' ? 'no' : 'sí') . "\n";

// ═══════════════════════════════════════════════════════════════════
echo "\n" . str_repeat('-', 56) . "\n";
echo "Comprobaciones: {$total} · Fallos: {$fallos}\n";

exit($fallos === 0 ? 0 : 1);
