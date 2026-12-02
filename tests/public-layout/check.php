<?php

declare(strict_types=1);

/**
 * Comprobación del documento que sirve el layout público.
 *
 *   php tests/public-layout/check.php
 *
 * No necesita servidor web ni MySQL: el estado de la base de datos se sustituye
 * por un SQLite en memoria con la tabla `settings` vacía, así que los servicios
 * que leen configuración devuelven sus valores por defecto en vez de fallar.
 *
 * Qué comprueba, y por qué:
 *  1. Que el CSS de la página se imprima en un `<style>` propio dentro del
 *     `<head>`, no dentro del `<body>` (era el defecto que se corrige).
 *  2. Que el HTML de la página siga siendo el mismo marcado de siempre.
 *  3. Que el JS de la página se imprima en un `<script>` propio al final del
 *     `<body>`, después del pie.
 *  4. Que el PHP guardado en la página se ejecute justo debajo de `<body>`.
 *  5. Que una página sin CSS, sin JS y sin PHP no imprima ninguna de las tres
 *     etiquetas: ni vacías ni con huecos.
 *  6. Que el CSS y el JS guardados lleguen íntegros (los «optimizadores» con
 *     expresiones regulares rompían `https://` y `content: " "`).
 *  7. Que un bloque PHP que lanza una excepción no rompa la página ni enseñe el
 *     error al visitante.
 *
 * La prueba imprime en stderr una línea `[PagePhpSnippet] Error ejecutando el PHP
 * de la página … boom` a propósito: es el caso 7, la excepción que debe quedar en
 * el log. No es un fallo.
 */

$_SERVER['SERVER_PORT']   ??= '80';
$_SERVER['HTTP_HOST']     ??= 'localhost';
$_SERVER['REQUEST_URI']   ??= '/';
$_SERVER['SCRIPT_NAME']   ??= '/index.php';
$_SERVER['REMOTE_ADDR']   ??= '127.0.0.1';

require __DIR__ . '/../../config/paths.php';

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    $path = APP_PATH . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($path)) {
        require_once $path;
    }
});

require_once APP_PATH . '/Helpers/functions.php';

use App\Core\Database;
use App\Core\View;
use App\Services\PagePhpSnippet;
use App\Services\PageRenderer;

// ── Base de datos de sustitución ─────────────────────────────────────────────
// `SettingService` no captura errores de conexión, así que sin esto el layout
// no llega a imprimirse. Con la tabla vacía, todos los servicios de
// configuración caen a sus valores por defecto, que es lo que queremos medir.
$sqlite = new PDO('sqlite::memory:');
$sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$sqlite->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$sqlite->exec(
    'CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, '
    . '"group" TEXT NOT NULL, "key" TEXT NOT NULL, value TEXT, type TEXT)'
);
// `FooterContentService::all()` consulta el catálogo de diseños del pie. Sin la
// tabla, el servicio lo anota en el log y sigue: se crea vacía para no ensuciar
// la salida de la prueba con un aviso esperado.
$sqlite->exec(
    'CREATE TABLE footer_designs (id INTEGER PRIMARY KEY AUTOINCREMENT, '
    . 'name TEXT, is_active INTEGER DEFAULT 0, content_html TEXT, content_css TEXT, '
    . 'content_js TEXT, created_at TEXT)'
);

$instancia = new ReflectionProperty(Database::class, 'instance');

// La propiedad es estática y privada; se escribe con reflexión solo aquí.
$instancia->setAccessible(true);
$instancia->setValue(null, $sqlite);

$GLOBALS['cfg'] = [
    'app_name'        => 'PePiuoX Editor',
    'app_url'         => 'http://localhost',
    'locale'          => 'es',
    'timezone'        => 'Europe/Madrid',
    'public_page_php' => true,
];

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

/**
 * Renderiza el layout público con los datos indicados y devuelve el documento.
 *
 * @param array<string, mixed> $page
 * @param array<string, string> $assets
 */
function renderLayout(array $page, array $assets, array $menu = []): string
{
    ob_start();
    View::partial('public.layout', [
        'page'      => $page,
        'menu'      => $menu,
        'content'   => (new PageRenderer())->buildPageHtml($page + $assets),
        'pageCss'   => $assets['css'] ?? '',
        'pageJs'    => $assets['js'] ?? '',
        'pagePhp'   => $assets['php'] ?? '',
        'appName'   => 'PePiuoX Editor',
        'authUser'  => null,
    ]);

    return (string) ob_get_clean();
}

// ═══════════════════════════════════════════════════════════════════════════
echo "== 1. El renderizador ya no mezcla las piezas ==\n";

$pagina = [
    'id'           => 7,
    'slug'         => 'demo',
    'title'        => 'Demo',
    'description'  => 'Página de prueba',
    'content_html' => '<body><div class="gjs-row"><p>Hola</p></div></body>',
    'content_css'  => '.gjs-row { display: table; content: " "; } .fondo { background: url(https://example.test/a.png); }',
    'content_js'   => 'var api = "https://example.test/api"; console.log(api);',
    'content_php'  => '<?php echo "PHP-SNIPPET"; ?>',
];

$renderer = new PageRenderer();
$html     = $renderer->buildPageHtml($pagina);
$piezas   = $renderer->pageAssets($pagina);

comprobar('buildPageHtml no imprime <style>', !str_contains($html, '<style'), $html);
comprobar('buildPageHtml no imprime <script>', !str_contains($html, '<script'), $html);
comprobar('buildPageHtml conserva el marcado del contenido', str_contains($html, 'gjs-row') && str_contains($html, 'Hola'));
comprobar('las etiquetas <body> del editor se retiran', !str_contains($piezas['html'], '<body'), $piezas['html']);

// ═══════════════════════════════════════════════════════════════════════════
echo "== 2. CSS y JS llegan íntegros ==\n";

comprobar('el CSS conserva `content: " "`', str_contains($piezas['css'], 'content: " "'), $piezas['css']);
comprobar('el CSS conserva la URL del fondo', str_contains($piezas['css'], 'https://example.test/a.png'));
comprobar('el JS conserva la URL completa', str_contains($piezas['js'], 'https://example.test/api'), $piezas['js']);
comprobar(
    'un `</script>` dentro del JS no cierra el bloque',
    str_contains($renderer->pageAssets(['content_js' => 'var s = "</script>";'])['js'], '<\/script')
);

// ═══════════════════════════════════════════════════════════════════════════
echo "== 3. El PHP de la página se ejecuta ==\n";

comprobar('un bloque vacío no imprime nada', PagePhpSnippet::render('   ') === '');
comprobar(
    'un bloque con echo devuelve su salida',
    PagePhpSnippet::render('echo "HOLA";') === 'HOLA'
);
comprobar(
    'el bloque puede mezclar PHP y HTML',
    PagePhpSnippet::render('<p><?php echo "X"; ?></p>') === '<p>X</p>'
);
comprobar(
    'una excepción no propaga el error y deja lo impreso',
    PagePhpSnippet::render('echo "ANTES"; throw new RuntimeException("boom");') === 'ANTES'
);

// ═══════════════════════════════════════════════════════════════════════════
echo "== 4. El documento público ordena las piezas ==\n";

$doc       = renderLayout($pagina, $piezas);
$posHead   = strpos($doc, '</head>');
$posStyle  = strpos($doc, '<style id="page-css">');
$posBody   = strpos($doc, '<body class="public-site">');
$posPhp    = strpos($doc, 'PHP-SNIPPET');
$posNav    = strpos($doc, '<nav ');
$posMain   = strpos($doc, '<main>');
$posFooter = strpos($doc, '</footer>');
$posScript = strpos($doc, '<script id="page-js">');
$posEnd    = strpos($doc, '</body>');
$posSistema = strpos($doc, 'css/public-site.css');

comprobar('el CSS de la página existe y tiene su etiqueta', $posStyle !== false);
comprobar('el CSS de la página va dentro del <head>', $posStyle !== false && $posStyle < $posHead);
comprobar(
    'los estilos del sistema viajan en su propia hoja (public-site.css)',
    $posSistema !== false,
    'no se encontró el enlace a public-site.css'
);
comprobar(
    'la hoja del sistema va dentro del <head> y antes del CSS de la página',
    $posSistema !== false && $posSistema < $posHead && $posStyle !== false && $posSistema < $posStyle
);
$posBootstrap = strpos($doc, 'vendor/bootstrap/bootstrap.min.css');

comprobar(
    'el layout público carga Bootstrap desde el propio proyecto',
    $posBootstrap !== false,
    'no se encontró el enlace local a Bootstrap'
);
comprobar(
    'la hoja del sistema va después de Bootstrap (si no, mandaría Bootstrap)',
    $posSistema !== false && $posBootstrap !== false && $posSistema > $posBootstrap
);
comprobar('el HTML de la página va en el <main>', $posMain !== false && $posNav !== false && $posNav < $posMain);
comprobar(
    'el PHP se ejecuta debajo de <body>',
    $posPhp !== false && $posBody !== false && $posPhp > $posBody
);
comprobar('el PHP va antes que la navbar', $posPhp !== false && $posNav !== false && $posPhp < $posNav);
comprobar('el JS de la página existe y tiene su etiqueta', $posScript !== false);
comprobar('el JS va después del pie', $posScript !== false && $posFooter !== false && $posScript > $posFooter);
comprobar('el JS va antes de </body>', $posScript !== false && $posEnd !== false && $posScript < $posEnd);
comprobar(
    'el JS va después del bundle de Bootstrap',
    $posScript !== false && $posScript > (int) strpos($doc, 'bootstrap.bundle.min.js')
);

// ═══════════════════════════════════════════════════════════════════════════
echo "== 5. Sin CSS, sin JS y sin PHP no se imprime nada ==\n";

$vacia = [
    'id'           => 8,
    'slug'         => 'vacia',
    'title'        => 'Vacía',
    'description'  => '',
    'content_html' => '<p>Solo texto</p>',
    'content_css'  => '',
    'content_js'   => '',
    'content_php'  => '',
];

$docVacio = renderLayout($vacia, []);

comprobar('no hay etiqueta de CSS de página', !str_contains($docVacio, 'id="page-css"'));
comprobar('no hay etiqueta de JS de página', !str_contains($docVacio, 'id="page-js"'));
comprobar('no hay PHP ejecutado', !str_contains($docVacio, 'PHP-SNIPPET'));
comprobar(
    'sin CSS de página no aparece ninguna etiqueta <style>',
    substr_count($docVacio, '<style') === 0,
    'etiquetas <style> encontradas: ' . substr_count($docVacio, '<style')
);
comprobar(
    'los estilos del sistema siguen ahí aunque la página no traiga CSS',
    str_contains($docVacio, 'css/public-site.css')
);

// CSS con solo espacios cuenta como vacío.
$soloEspacios = renderLayout(
    $vacia + ['content_css' => "   \n\t ", 'content_js' => "  \n ", 'content_php' => "  \n "],
    ['css' => "   \n\t ", 'js' => "  \n ", 'php' => "  \n "]
);
comprobar('CSS/JS/PHP con solo espacios no imprimen etiqueta', !str_contains($soloEspacios, 'id="page-css"')
    && !str_contains($soloEspacios, 'id="page-js"'));

// ═══════════════════════════════════════════════════════════════════════════
echo "== 6. Una página con HTML vacío no rompe el documento ==\n";

$docSinHtml = renderLayout(
    ['id' => 9, 'slug' => 'vacia2', 'title' => 'Sin HTML', 'description' => '', 'content_html' => ''],
    []
);
comprobar('se pinta el aviso de página en construcción', str_contains($docSinHtml, 'en construcción'));
comprobar('el documento sigue cerrando bien', str_contains($docSinHtml, '</body>') && str_contains($docSinHtml, '</html>'));

// ═══════════════════════════════════════════════════════════════════════════
echo "== 7. La portada tampoco lleva CSS en el cuerpo ==\n";

$landingData = \App\Services\LandingContentService::all();
$marcado     = View::renderStandalone('public.landing', ['landing' => $landingData, 'appName' => 'PePiuoX']);
$hoja        = View::renderStandalone('public.landing_styles');

comprobar('el marcado de la portada no trae <style>', !str_contains($marcado, '<style'));
comprobar('la hoja de la portada viene sin etiquetas', !str_contains($hoja, '<style'), substr($hoja, 0, 80));
comprobar('la hoja conserva las reglas de la portada', str_contains($hoja, '.landing-hero'));

// ═══════════════════════════════════════════════════════════════════════════
echo "\nResultado: {$total} comprobaciones, {$fallos} fallos\n";
exit($fallos === 0 ? 0 : 1);
