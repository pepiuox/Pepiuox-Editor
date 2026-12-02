<?php

declare(strict_types=1);

/**
 * Regresión del manejador de errores del router.
 *
 *   php tests/rutas/error-handler.php            # SQLSTATE de PDO (el caso real)
 *   php tests/rutas/error-handler.php ajax       # lo mismo, petición AJAX
 *   php tests/rutas/error-handler.php 403        # excepción con código HTTP real
 *   php tests/rutas/error-handler.php 0          # excepción sin código
 *
 * ── Qué problema vigila ─────────────────────────────────────────────
 * `Router::handleException()` pasaba `Throwable::getCode()` tal cual a
 * `Response::abort(int $code)`. `PDOException::getCode()` no devuelve un HTTP:
 * devuelve el SQLSTATE como texto (`'42S02'`). El resultado era un `TypeError`
 * que sustituía al error de verdad y escondía la causa:
 *
 *   Response::abort(): Argument #1 ($code) must be of type int, string given
 *
 * Y como el `TypeError` ocurría dentro del propio manejador de errores, no
 * quedaba ni rastro del fallo original en la página.
 *
 * ── Cómo se comprueba ───────────────────────────────────────────────
 * Se lanza una ruta que falla de verdad y se despacha con el router real. La
 * respuesta acaba en `exit` (dentro de `Response`), así que las comprobaciones
 * viven en una función de apagado que lee la salida capturada.
 *
 * Código de salida: 0 si todo pasa, 1 si algo falla.
 */

$escenario = strtolower(trim((string) ($argv[1] ?? 'sqlstate')));

$_SERVER['SERVER_PORT']   ??= '80';
$_SERVER['HTTP_HOST']     ??= 'localhost';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI']    = '/__prueba-manejador-errores';

// La rama AJAX del manejador se elige por cabecera, igual que en producción.
if ($escenario === 'ajax') {
    $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
}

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

use App\Core\Request;
use App\Core\Router;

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

// El modo depuración decide si el detalle técnico puede aparecer en la página.
$cfgConfig = require CONFIG_PATH . '/config.php';
$debug     = (bool) ($cfgConfig['debug'] ?? false);

// ── La ruta que falla ────────────────────────────────────────────────
// `SELECT 1 FROM __tabla_que_no_existe__` produce un PDOException con código
// SQLSTATE de texto ('42S02') sin depender de que la base esté corrupta. Si la
// conexión misma falla, la excepción también trae código de texto: el caso que
// esta prueba vigila se reproduce igual.
$provocarPdo = static function (): void {
    App\Core\Database::connection()->query('SELECT 1 FROM __tabla_que_no_existe__');
};

$handler = in_array($escenario, ['sqlstate', 'ajax'], true)
    ? $provocarPdo
    : static function () use ($escenario): void {
        throw new \RuntimeException('Fallo provocado por la prueba', (int) $escenario);
    };

$router = new Router();
$router->get('/__prueba-manejador-errores', $handler);

// ── Comprobaciones, al terminar el script ────────────────────────────
ob_start();
register_shutdown_function(static function () use ($escenario, $debug): void {
    $salida = (string) ob_get_clean();

    echo "== Escenario: {$escenario} ==\n";

    // El síntoma exacto que motivó esta prueba.
    comprobar(
        'la respuesta no es un TypeError del propio manejador',
        !preg_match('/TypeError|must be of type int|Argument #1/', $salida),
        substr($salida, 0, 160)
    );

    if ($escenario === 'ajax') {
        comprobar(
            'responde JSON de error',
            str_contains($salida, '"success":false'),
            substr($salida, 0, 160)
        );
        comprobar(
            'el estado es 500, no el SQLSTATE',
            !str_contains($salida, '42S02")') && !preg_match('/"code"\s*:\s*"?42S02/', $salida),
            substr($salida, 0, 160)
        );
        comprobar(
            'el mensaje al cliente es genérico',
            str_contains($salida, 'Error interno del servidor'),
            substr($salida, 0, 160)
        );
    } else {
        $codigoEsperado = $escenario === '403' ? '403' : '500';
        $tituloEsperado = $escenario === '403' ? 'Prohibido' : 'Error interno del servidor';

        comprobar(
            "la página de error declara el código {$codigoEsperado}",
            str_contains($salida, '<div class="error-code">' . $codigoEsperado . '</div>'),
            substr($salida, 0, 200)
        );
        comprobar(
            'el título corresponde al código',
            str_contains($salida, $tituloEsperado),
            substr($salida, 0, 200)
        );
        comprobar(
            'es una página HTML completa',
            str_contains($salida, '<!DOCTYPE html>') && str_contains($salida, '</html>')
        );

        // El detalle técnico solo puede salir con APP_DEBUG activado.
        $aguja = in_array($escenario, ['sqlstate', 'ajax'], true) ? 'SQLSTATE' : 'Fallo provocado';
        if ($debug) {
            comprobar(
                'con depuración activa el detalle técnico aparece',
                str_contains($salida, $aguja),
                'no aparece el detalle de la excepción'
            );
        } else {
            comprobar(
                'el detalle técnico no se filtra al visitante',
                !str_contains($salida, $aguja),
                'la página muestra el error interno de la excepción'
            );
            comprobar(
                'no queda un párrafo de mensaje vacío',
                !str_contains($salida, '<p class="error-msg"></p>')
            );
        }
    }

    echo "Resultado: {$GLOBALS['total']} comprobaciones, {$GLOBALS['fallos']} fallos\n";

    if ($GLOBALS['fallos'] > 0) {
        exit(1);
    }
});

$router->dispatch(new Request());
