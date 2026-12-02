<?php

declare(strict_types=1);

/**
 * El lienzo del builder carga los estilos del sitio público.
 *
 *   php tests/builder/canvas.php
 *
 * ── Qué se comprueba ────────────────────────────────────────────────
 *  1. `views/partials/editor-assets-body.php` publica el contexto del sitio
 *     (hoja pública, hoja del tema, tema claro/oscuro y ámbito) ANTES de cargar
 *     `grapesjs-shared.js`, que es quien lo consume al arrancar.
 *  2. La hoja del sistema vive en `public/assets/css/public-site.css` y el
 *     layout público la enlaza: una sola definición para el sitio y el lienzo.
 *  3. Los tres editores visuales (páginas, plantillas y pie) aplican el contexto
 *     al iframe.
 *  4. El panel NO carga ninguna de las dos hojas públicas: el aislamiento que
 *     evita que el tema del sitio repinte el admin.
 *  5. La vista previa del builder deja de montar su propio `<head>` a mano.
 *
 * El comportamiento del JavaScript se prueba aparte, sin navegador:
 *   node tests/builder/canvas.test.js
 */

$_SERVER['SERVER_PORT'] ??= '80';
$_SERVER['HTTP_HOST']   ??= 'localhost';
$_SERVER['REQUEST_URI'] ??= '/';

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
require_once APP_PATH . '/Helpers/public_settings.php';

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
 * Devuelve el contenido de un archivo del proyecto.
 */
$leer = static function (string $relativo): string {
    $ruta = ROOT_PATH . '/' . ltrim($relativo, '/');

    return is_file($ruta) ? (string) file_get_contents($ruta) : '';
};

// ─────────────────────────────────────────────────────────────────────
echo "== 1. El parcial publica el contexto del sitio ==\n";

ob_start();
require VIEWS_PATH . '/partials/editor-assets-body.php';
$parcial = (string) ob_get_clean();

comprobar('el parcial anuncia window.EDITOR_CANVAS', str_contains($parcial, 'window.EDITOR_CANVAS'));
comprobar('la hoja pública viaja en el contexto', (bool) preg_match('~"siteCss":"[^"]*css/public-site\.css\?v=\d+"~', $parcial));
comprobar('la hoja del tema viaja en el contexto', (bool) preg_match('~"themeCss":"[^"]*public-theme\.css\?v=[^"]+"~', $parcial));
comprobar('el tema claro/oscuro viaja en el contexto', (bool) preg_match('/"dark":(true|false)/', $parcial));
comprobar('el ámbito `public-site` viaja en el contexto', str_contains($parcial, '"bodyClass":"public-site"'));
comprobar(
    'el contexto se declara ANTES de grapesjs-shared.js',
    // Se busca la etiqueta real (por su ruta), no la mención del comentario.
    strpos($parcial, 'window.EDITOR_CANVAS') < strpos($parcial, 'js/grapesjs-shared.js')
);
comprobar(
    'el contexto no rompe el bloque de script (sin </script> dentro)',
    substr_count($parcial, '<script') === substr_count($parcial, '</script>')
);

// ─────────────────────────────────────────────────────────────────────
echo "\n== 2. Una sola definición del sistema visual ==\n";

$hoja = $leer('public/assets/css/public-site.css');
comprobar('existe public/assets/css/public-site.css', $hoja !== '');
comprobar('define los tokens del sistema', str_contains($hoja, '--bg-main') && str_contains($hoja, '--accent'));
comprobar('incluye la navbar pública', str_contains($hoja, '.navbar-main'));
comprobar('incluye los botones de marca', str_contains($hoja, '.btn-accent'));
comprobar('respeta el movimiento reducido', str_contains($hoja, 'prefers-reduced-motion'));
comprobar('no lleva etiquetas HTML dentro', !str_contains($hoja, '<style') && !str_contains($hoja, '</style>'));

$layout = $leer('views/public/layout.php');
comprobar('el layout público enlaza la hoja compartida', str_contains($layout, 'public_site_css_url()'));
comprobar(
    'el layout ya no repite el CSS del sistema en línea',
    !str_contains($layout, '--bg-main'),
    'quedan tokens dentro de la vista: se duplicaría la definición'
);
comprobar(
    'el layout sigue pidiendo la fuente que declara la hoja (ahora en local)',
    str_contains($layout, "asset_versioned('vendor/fonts/inter.css')")
);

// ─────────────────────────────────────────────────────────────────────
echo "\n== 3. Los tres editores aplican el contexto ==\n";

foreach ([
    'views/pages/builder.php'          => 'el editor de páginas',
    'views/templates/edit.php'         => 'el editor de plantillas',
    'views/settings/footer-builder.php' => 'el constructor del pie',
] as $archivo => $nombre) {
    $contenido = $leer($archivo);
    comprobar("{$nombre} llama a attachCanvasContext", str_contains($contenido, 'attachCanvasContext('));
    comprobar(
        "{$nombre} sigue pidiendo las hojas a EditorKit",
        str_contains($contenido, 'CANVAS_STYLES')
    );
}

// ─────────────────────────────────────────────────────────────────────
echo "\n== 4. El panel y el editor no cargan los estilos públicos ==\n";

$admin = $leer('views/layouts/admin.php');
comprobar('el layout del panel no enlaza la hoja pública', !str_contains($admin, 'public-site.css'));
comprobar('el layout del panel no enlaza la hoja del tema', !str_contains($admin, 'public-theme.css'));
comprobar('el layout del panel sigue usando maker.css', str_contains($admin, 'css/maker.css'));

$head = $leer('views/partials/editor-assets-head.php');
comprobar('la cabecera del editor no enlaza la hoja pública', !str_contains($head, 'public-site.css'));
comprobar('la cabecera del editor no enlaza la hoja del tema', !str_contains($head, 'public-theme.css'));

// ─────────────────────────────────────────────────────────────────────
echo "\n== 5. La vista previa usa las mismas hojas ==\n";

$builder = $leer('views/pages/builder.php');
comprobar('la vista previa delega en EditorKit.previewDocument', str_contains($builder, 'EditorKit.previewDocument('));
comprobar(
    'la vista previa comprueba que la función existe antes de usarla',
    (bool) preg_match("/typeof\s+EditorKit\.previewDocument\s*===\s*'function'/", $builder),
    'sin la guardia, una copia antigua de EditorKit en caché deja la vista previa rota'
);

// ─────────────────────────────────────────────────────────────────────
echo "\n== 6. Los activos del editor no se quedan en caché vieja ==\n";

// Un asset sin `?v=` se sirve desde caché tras un despliegue. Ya pasó: el HTML
// pedía una función nueva de EditorKit y el navegador tenía la copia antigua, así
// que el editor se quedaba sin bloques.
$body = $leer('views/partials/editor-assets-body.php');
comprobar('grapesjs-shared.js va versionado', str_contains($body, "asset_versioned('js/grapesjs-shared.js')"));
comprobar('blocks-library.js va versionado', str_contains($body, "asset_versioned('js/blocks-library.js')"));
comprobar('la hoja de bloques va versionada', str_contains($head, "asset_versioned('css/blocks-library.css')"));

foreach (['views/pages/builder.php', 'views/templates/edit.php', 'views/settings/footer-builder.php'] as $archivo) {
    $contenido = $leer($archivo);
    comprobar(
        basename($archivo) . ': la llamada nueva va protegida con typeof',
        (bool) preg_match("/typeof\s+(EditorKit|kit)\.attachCanvasContext\s*===\s*'function'/", $contenido)
    );
}

// ─────────────────────────────────────────────────────────────────────
echo "\n== 7. GrapesJS y sus plugins se sirven desde el propio proyecto ==\n";

// Nada de CDN para el motor del editor: si jsDelivr falla o no hay internet, el
// builder tiene que seguir funcionando.
$vendor = [
    'vendor/grapesjs/grapes.min.js'   => 'núcleo de GrapesJS',
    'vendor/grapesjs/grapes.min.css'  => 'hoja de GrapesJS',
    'vendor/grapesjs/blocks-basic.js' => 'plugin blocks-basic',
    'vendor/grapesjs/plugin-forms.js' => 'plugin forms',
    'vendor/grapesjs/tabs.min.js'     => 'plugin tabs',
    'vendor/grapesjs/custom-code.js'  => 'plugin custom-code',
    'vendor/grapesjs/touch.min.js'    => 'plugin touch',
    'vendor/grapesjs/plugin-export.js' => 'plugin export',
];
foreach ($vendor as $relativo => $descripcion) {
    $ruta = PUBLIC_PATH . '/assets/' . $relativo;
    comprobar("existe {$descripcion} en local", is_file($ruta) && filesize($ruta) > 1000,
        $relativo . ' -> ' . (is_file($ruta) ? filesize($ruta) . ' B' : 'no existe'));
}

comprobar('el núcleo local es UMD (se puede cargar con <script src>)',
    str_contains((string) file_get_contents(PUBLIC_PATH . '/assets/vendor/grapesjs/grapes.min.js'), 'module.exports'));

$headEditor = $leer('views/partials/editor-assets-head.php');
comprobar('la hoja de GrapesJS se pide en local',
    str_contains($headEditor, "asset_versioned('vendor/grapesjs/grapes.min.css')"));

foreach ($vendor as $relativo => $descripcion) {
    if (str_ends_with($relativo, '.css')) {
        continue;
    }
    comprobar('el parcial carga ' . $descripcion . ' en local',
        str_contains($body, "asset_versioned('" . $relativo . "')"));
}

comprobar('el editor ya no pide GrapesJS al CDN',
    !preg_match('~<script[^>]+cdn\.jsdelivr\.net/npm/grapesjs~', $body . $headEditor),
    'queda alguna referencia a jsDelivr para GrapesJS');

comprobar('existe la ficha de versiones y procedencia',
    is_file(PUBLIC_PATH . '/assets/vendor/grapesjs/README.md'));

// La API de registro por nombre está obsoleta en GrapesJS 0.23: se pasan funciones.
$kit = $leer('public/assets/js/grapesjs-shared.js');
comprobar('EditorKit entrega las funciones de plugin',
    str_contains($kit, 'function readyPlugins'));
comprobar('EditorKit ya no usa la API obsoleta plugins.add',
    !str_contains($kit, 'plugins.add('));
comprobar('EditorKit envuelve cada plugin para que un fallo no tumbe el editor',
    str_contains($kit, 'function guardedPlugin'));
comprobar('no queda el plugin roto de Bootstrap 5 en la lista',
    !(bool) preg_match("/PLUGIN_NAMES\s*=\s*\[[^\]]*blocks-bootstrap5/s", $kit));

foreach ([
    'views/pages/builder.php'           => 'el editor de páginas',
    'views/templates/edit.php'          => 'el editor de plantillas',
    'views/settings/footer-builder.php' => 'el constructor del pie',
] as $archivo => $nombre) {
    $contenido = $leer($archivo);
    comprobar("{$nombre} usa readyPlugins", str_contains($contenido, 'readyPlugins('));
    comprobar("{$nombre} ya no pasa pluginsOpts", !str_contains($contenido, 'pluginsOpts:'));
}

// ─────────────────────────────────────────────────────────────────────
echo "\n== 8. CodeMirror, Bootstrap e iconos también en local ==\n";

$ficherosLocales = [
    'vendor/bootstrap/bootstrap.min.css',
    'vendor/bootstrap/bootstrap.bundle.min.js',
    'vendor/bootstrap-icons/bootstrap-icons.min.css',
    'vendor/bootstrap-icons/fonts/bootstrap-icons.woff2',
    'vendor/codemirror/lib/codemirror.min.js',
    'vendor/codemirror/lib/codemirror.min.css',
    'vendor/codemirror/theme/dracula.min.css',
    'vendor/codemirror/addon/fold/foldgutter.min.css',
    'vendor/codemirror/addon/fold/foldcode.min.js',
    'vendor/codemirror/addon/fold/brace-fold.min.js',
    'vendor/codemirror/addon/fold/xml-fold.min.js',
    'vendor/codemirror/addon/edit/matchbrackets.min.js',
    'vendor/codemirror/addon/edit/closetag.min.js',
    'vendor/codemirror/addon/edit/closebrackets.min.js',
    'vendor/codemirror/addon/selection/active-line.min.js',
    'vendor/codemirror/mode/xml/xml.min.js',
    'vendor/codemirror/mode/css/css.min.js',
    'vendor/codemirror/mode/javascript/javascript.min.js',
    'vendor/codemirror/mode/htmlmixed/htmlmixed.min.js',
    'vendor/codemirror/mode/php/php.min.js',
    'vendor/codemirror/mode/clike/clike.min.js',
];
$faltan = [];
foreach ($ficherosLocales as $relativo) {
    if (!is_file(PUBLIC_PATH . '/assets/' . $relativo) || filesize(PUBLIC_PATH . '/assets/' . $relativo) < 200) {
        $faltan[] = $relativo;
    }
}
comprobar('están todos los ficheros locales (' . count($ficherosLocales) . ')', $faltan === [], implode(', ', $faltan));

// Los iconos de Bootstrap cargan su tipografía con una ruta relativa: si el CSS
// no viaja con la carpeta `fonts/`, los iconos salen como cuadros.
$cssIconos = (string) @file_get_contents(PUBLIC_PATH . '/assets/vendor/bootstrap-icons/bootstrap-icons.min.css');
comprobar('la hoja de iconos apunta a sus tipografías relativas',
    str_contains($cssIconos, 'fonts/bootstrap-icons.woff2'));

comprobar('el panel carga Bootstrap e iconos en local',
    str_contains($admin, "asset_versioned('vendor/bootstrap/bootstrap.min.css')")
    && str_contains($admin, "asset_versioned('vendor/bootstrap-icons/bootstrap-icons.min.css')")
    && str_contains($admin, "asset_versioned('vendor/bootstrap/bootstrap.bundle.min.js')"));
comprobar('el panel ya no pide Bootstrap al CDN',
    !str_contains($admin, 'cdn.jsdelivr.net/npm/bootstrap'));

comprobar('la cabecera del editor carga CodeMirror en local',
    str_contains($head, "asset_versioned('vendor/codemirror/lib/codemirror.min.css')")
    && str_contains($head, "asset_versioned('vendor/codemirror/theme/dracula.min.css')")
    && str_contains($head, "asset_versioned('vendor/codemirror/addon/fold/foldgutter.min.css')"));
comprobar('el cuerpo del editor carga las quince piezas de CodeMirror en local',
    substr_count($body, "asset_versioned('vendor/codemirror/") === 15,
    'encontradas: ' . substr_count($body, "asset_versioned('vendor/codemirror/"));

$layoutPublico = $leer('views/public/layout.php');
comprobar('la web pública carga Bootstrap e iconos en local',
    str_contains($layoutPublico, "asset_versioned('vendor/bootstrap/bootstrap.min.css')")
    && str_contains($layoutPublico, "asset_versioned('vendor/bootstrap-icons/bootstrap-icons.min.css')")
    && str_contains($layoutPublico, "asset_versioned('vendor/bootstrap/bootstrap.bundle.min.js')"));
comprobar('la web pública ya no pide Bootstrap al CDN',
    !str_contains($layoutPublico, 'cdn.jsdelivr.net/npm/bootstrap'));

comprobar('el lienzo recibe las hojas locales del servidor',
    str_contains($body, "'bootstrap' => asset_versioned('vendor/bootstrap/bootstrap.min.css')")
    && str_contains($body, "'icons'     => asset_versioned('vendor/bootstrap-icons/bootstrap-icons.min.css')"));

// ─────────────────────────────────────────────────────────────────────
echo "\n== 9. Fuentes locales y Font Awesome fuera ==\n";

$fuentes = [
    'vendor/fonts/inter.css'            => 'hoja de Inter',
    'vendor/fonts/jetbrains-mono.css'   => 'hoja de JetBrains Mono',
    'vendor/fonts/inter/1.woff2'        => 'Inter latin-ext',
    'vendor/fonts/inter/2.woff2'        => 'Inter latin',
    'vendor/fonts/jetbrains-mono/1.woff2' => 'JetBrains latin-ext',
    'vendor/fonts/jetbrains-mono/2.woff2' => 'JetBrains latin',
];
foreach ($fuentes as $relativo => $descripcion) {
    $ruta = PUBLIC_PATH . '/assets/' . $relativo;
    comprobar("existe {$descripcion}", is_file($ruta) && filesize($ruta) > 500,
        $relativo . ' -> ' . (is_file($ruta) ? filesize($ruta) . ' B' : 'no existe'));
}

$cssInter = (string) @file_get_contents(PUBLIC_PATH . '/assets/vendor/fonts/inter.css');
comprobar('la hoja de Inter no apunta a Google', !str_contains($cssInter, 'fonts.gstatic.com') && !str_contains($cssInter, 'fonts.googleapis.com'));
comprobar('la hoja de Inter declara los cuatro pesos', substr_count($cssInter, 'font-weight') === 8);
comprobar('la hoja de Inter usa rutas locales', str_contains($cssInter, 'url("inter/'));

comprobar('el panel carga las fuentes en local',
    str_contains($admin, "asset_versioned('vendor/fonts/inter.css')")
    && str_contains($admin, "asset_versioned('vendor/fonts/jetbrains-mono.css')"));
comprobar('la cabecera del editor carga las fuentes en local',
    str_contains($head, "asset_versioned('vendor/fonts/inter.css')")
    && str_contains($head, "asset_versioned('vendor/fonts/jetbrains-mono.css')"));
comprobar('la web pública carga Inter en local',
    str_contains($layoutPublico, "asset_versioned('vendor/fonts/inter.css')"));

$sinFuentesCdn = preg_match('~fonts\.googleapis\.com|fonts\.gstatic\.com~', $body . $head . $layoutPublico . $admin);
comprobar('ninguna vista pide fuentes a Google', $sinFuentesCdn === 0, 'quedan ' . $sinFuentesCdn . ' referencias');

// Font Awesome no se usa: ningún bloque ni vista emite una clase `fa-*` real.
// La única mención que queda está en un comentario de `blocks-library.js`.
$usosFa = 0;
foreach (glob(PUBLIC_PATH . '/assets/js/blocks/*.js') ?: [] as $ficheroBloques) {
    $usosFa += preg_match_all('~class="fa[srb]\b|\bfa-(solid|regular|brands)\b~', (string) file_get_contents($ficheroBloques));
}
foreach (['views/pages/builder.php', 'views/templates/edit.php', 'views/settings/footer-builder.php'] as $archivo) {
    $usosFa += preg_match_all('~class="fa[srb]\b|\bfa-(solid|regular|brands)\b~', $leer($archivo));
}
comprobar('no se usa ninguna clase de Font Awesome', $usosFa === 0, 'usos: ' . $usosFa);
comprobar('el editor ya no carga Font Awesome',
    !str_contains($head, 'fontawesome') && !str_contains($body, 'fontawesome'));

// GrapesJS pide Font Awesome 4.7 a cdnjs y manda telemetría a app.grapesjs.com
// por defecto. Con la interfaz propia sobran las dos cosas.
foreach ([
    'views/pages/builder.php'           => 'el editor de páginas',
    'views/templates/edit.php'          => 'el editor de plantillas',
    'views/settings/footer-builder.php' => 'el constructor del pie',
] as $archivo => $nombre) {
    $contenido = $leer($archivo);
    comprobar("{$nombre} no pide iconos a cdnjs", str_contains($contenido, "cssIcons: ''"));
    comprobar("{$nombre} no manda telemetría", str_contains($contenido, 'telemetry: false'));
}

// ─────────────────────────────────────────────────────────────────────
echo "\n== 10. Subidas del editor con token CSRF ==\n";

comprobar('el contexto del editor lleva el token CSRF',
    str_contains($body, "'csrf'      => \\App\\Core\\CSRF::token()"));
comprobar('EditorKit expone el cargador con token',
    str_contains($kit, 'function uploadAssets') && str_contains($kit, 'function csrfToken'));
comprobar('EditorKit añade el token al FormData',
    str_contains($kit, "formData.append('_csrf_token', token)"));
comprobar('el constructor del pie usa el cargador con token',
    str_contains($leer('views/settings/footer-builder.php'), 'kit.uploadAssets('));
comprobar('el editor de plantillas envía el token en su subida',
    str_contains($leer('views/templates/edit.php'), "formData.append('_csrf_token'"));

echo "\nResultado: {$total} comprobaciones, {$fallos} fallos\n";

if ($fallos > 0) {
    exit(1);
}
