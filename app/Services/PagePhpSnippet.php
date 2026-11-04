<?php

declare(strict_types=1);

namespace App\Services;

use Throwable;

/**
 * Ejecuta el PHP que el editor guarda en `pages.content_php`.
 *
 * El layout público imprime este resultado justo debajo de `<body>`, que es el
 * sitio donde un bloque de PHP tiene que correr: antes que el marcado de la
 * página y antes que cualquier HTML que dependa de sus variables.
 *
 * ── Frontera de confianza (leer antes de tocar esto) ────────────────────────
 *
 * El contenido ejecutado **no es texto**: es código PHP que se guarda en la
 * base de datos y se ejecuta en cada visita a la página publicada. Quien pueda
 * guardar `content_php` (permiso de edición de páginas) obtiene ejecución de
 * código en el servidor. Consecuencias asumidas, por eso existe
 * `public_page_php` en `config/config.php`:
 *
 *   - `public_page_php = true` (valor por defecto): el bloque se ejecuta.
 *   - `public_page_php = false` (o `PUBLIC_PAGE_PHP=false` en el entorno): el
 *     bloque se ignora en silencio; el código sigue guardado en la fila.
 *
 * Lo que **no** hace esta clase, y conviene no creer que hace: no valida el
 * código, no lo audita, no limita lo que puede llamar. No es un sandbox. Un
 * `exit` dentro del bloque termina la petición, y un error no detectado se
 * registra en el log y deja el resto de la página en pie.
 *
 * @package App\Services
 * @since   2026-11-02
 */
final class PagePhpSnippet
{
    /**
     * Evita que un bloque que renderiza otra página vuelva a entrar aquí y
     * encadene ejecuciones sin fin.
     */
    private static bool $rendering = false;

    /**
     * Ejecuta un bloque de PHP y devuelve lo que haya impreso.
     *
     * Un bloque vacío o solo con espacios no imprime nada: así el layout no
     * emite un hueco inútil cuando la página no tiene PHP. Si el bloque lanza
     * una excepción, se registra y se devuelve lo impreso hasta el fallo, sin
     * propagar el error a la página y sin enseñar el mensaje al visitante.
     *
     * @param string $code    Contenido de `pages.content_php`, sin `<?php`.
     * @param string $context Identifying de la página para el registro de errores.
     */
    public static function render(string $code, string $context = ''): string
    {
        $code = trim($code);

        if ($code === '' || !self::enabled() || self::$rendering) {
            return '';
        }

        $level  = ob_get_level();
        $output = '';

        self::$rendering = true;
        ob_start();

        try {
            // El bloque se evalúa dentro de una función estática para que no vea
            // las variables del layout.
            //
            // Hay dos formas de escribirlo y las dos tienen que funcionar:
            //   - PHP suelto (`echo $anio;`), que es lo que guarda el editor
            //     cuando el autor escribe código a secas. Se evalúa tal cual.
            //   - Plantilla con etiquetas de apertura de PHP mezcladas con
            //     marcado. Ahí primero hay que entrar en modo HTML: la marca de
            //     cierre de PHP deja el intérprete en modo marcado y las
            //     etiquetas del propio bloque se encargan de volver a PHP.
            //
            // Sin esta distinción, un bloque de PHP suelto se imprimía como
            // texto literal en la página.
            (static function (string $snippet): void {
                if (str_contains($snippet, '<?')) {
                    eval('?>' . $snippet);
                    return;
                }

                eval($snippet);
            })($code);
        } catch (Throwable $e) {
            error_log(sprintf(
                '[PagePhpSnippet] Error ejecutando el PHP de la página %s: %s en %s:%d',
                $context !== '' ? $context : '(sin slug)',
                $e->getMessage(),
                $e->getFile(),
                $e->getLine()
            ));
        } finally {
            // Se cierran todos los búferes que abriera el bloque, no solo el
            // propio: uno olvidado desviaría la salida del resto de la página.
            while (ob_get_level() > $level) {
                $output = (string) ob_get_clean() . $output;
            }

            self::$rendering = false;
        }

        return $output;
    }

    /**
     * Interruptor del dueño del sitio (`config/config.php` → `public_page_php`).
     *
     * Cerrado por defecto a fallar abierto no: si la configuración no se pudo
     * cargar, se ejecuta igualmente, porque el valor esperado del proyecto es
     * «activado» y desactivarlo es una decisión explícita del dueño.
     */
    private static function enabled(): bool
    {
        return (bool) ($GLOBALS['cfg']['public_page_php'] ?? true);
    }
}
