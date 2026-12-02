<?php

declare(strict_types=1);

/**
 * Las dependencias de terceros se sirven desde el propio proyecto.
 *
 *   php tests/vendor/check.php
 *
 * ── Qué vigila ──────────────────────────────────────────────────────
 * Que no vuelva a colarse una etiqueta que pida un recurso a un servidor
 * ajeno: `<script src="http…">`, `<link href="http…">`, `@import url(http…)` o
 * `url(http…)` dentro de un CSS. Son las cuatro formas en que una página acaba
 * dependiendo de que un CDN esté vivo y de que su versión no cambie.
 *
 * No cuenta como dependencia:
 *   - las URLs de contenido de los bloques de ejemplo (placehold.co, unsplash,
 *     openstreetmap, youtube): son imágenes y mapas de muestra, no librerías;
 *   - los identificadores de espacio de nombres (w3.org, sitemaps.org, schema.org);
 *   - los proveedores de analítica, que solo se emiten si el dueño los configura.
 */

$_SERVER['SERVER_PORT'] ??= '80';
$_SERVER['HTTP_HOST']   ??= 'localhost';

require __DIR__ . '/../../config/paths.php';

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
 * Devuelve los ficheros del proyecto que pueden cargar recursos.
 *
 * @return list<string>
 */
function ficherosDelProyecto(): array
{
    $rutas  = [ROOT_PATH . '/app', ROOT_PATH . '/config', ROOT_PATH . '/views', ROOT_PATH . '/public'];
    $salida = [];

    foreach ($rutas as $base) {
        $iterador = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterador as $fichero) {
            $ruta = str_replace('\\', '/', $fichero->getPathname());
            if (!preg_match('/\.(php|js|css)$/', $ruta)) {
                continue;
            }
            if (str_contains($ruta, '/assets/vendor/')) {
                continue;
            }
            $salida[] = $ruta;
        }
    }

    return $salida;
}

// ─────────────────────────────────────────────────────────────────────
echo "== 1. Ninguna etiqueta pide recursos a un servidor ajeno ==\n";

$patrones = [
    'script'   => '/<script[^>]+src\s*=\s*["\']https?:\/\//i',
    'link'     => '/<link[^>]+href\s*=\s*["\']https?:\/\//i',
    'import'   => '/@import\s+url\(\s*["\']?https?:\/\//i',
    'css url'  => '/url\(\s*["\']?https?:\/\//i',
];

$infracciones = [];
// Excepción documentada: este servicio **genera** las etiquetas de los
// proveedores de analítica que el dueño configure (Google Tag Manager, Plausible,
// Yandex…). No es una dependencia del proyecto: sin configuración no emite nada.
$excepciones = ['app/Services/AnalyticsProvidersService.php'];

foreach (ficherosDelProyecto() as $fichero) {
    $relativo = str_replace(ROOT_PATH . '/', '', $fichero);
    if (in_array($relativo, $excepciones, true)) {
        continue;
    }
    $contenido = (string) file_get_contents($fichero);
    foreach ($patrones as $tipo => $patron) {
        if (preg_match_all($patron, $contenido, $coincidencias)) {
            foreach ($coincidencias[0] as $encontrado) {
                $infracciones[] = $relativo . ' [' . $tipo . '] ' . mb_substr(trim($encontrado), 0, 70);
            }
        }
    }
}

comprobar('cero recursos externos en app/, config/, views/ y public/', $infracciones === [],
    implode(' | ', array_slice($infracciones, 0, 6)));

// ─────────────────────────────────────────────────────────────────────
echo "\n== 2. Las librerías están en su sitio y con su versión ==\n";

$esperadas = [
    'vendor/bootstrap/bootstrap.min.css'               => 'Bootstrap',
    'vendor/bootstrap-icons/bootstrap-icons.min.css'   => 'Bootstrap Icons',
    'vendor/codemirror/lib/codemirror.min.js'          => 'CodeMirror',
    'vendor/grapesjs/grapes.min.js'                    => 'GrapesJS',
    'vendor/chartjs/chart.umd.min.js'                  => 'Chart.js',
    'vendor/fonts/inter.css'                           => 'Inter',
    'vendor/fonts/jetbrains-mono.css'                  => 'JetBrains Mono',
];
foreach ($esperadas as $relativo => $nombre) {
    $ruta = PUBLIC_PATH . '/assets/' . $relativo;
    comprobar("existe {$nombre}", is_file($ruta) && filesize($ruta) > 1000,
        is_file($ruta) ? filesize($ruta) . ' B' : 'no existe');
}

// La cabecera del bundle es la prueba de qué versión se está sirviendo.
$cabeceras = [
    'vendor/grapesjs/grapes.min.js'     => 'grapesjs - 0.23.9',
    'vendor/chartjs/chart.umd.min.js'   => 'Chart.js v4.6.2',
    'vendor/codemirror/lib/codemirror.min.js' => null,
];
foreach ($cabeceras as $relativo => $aguja) {
    if ($aguja === null) {
        continue;
    }
    $contenido = (string) file_get_contents(PUBLIC_PATH . '/assets/' . $relativo);
    comprobar("la versión declarada coincide ({$aguja})", str_contains($contenido, $aguja),
        mb_substr($contenido, 0, 60));
}

// ─────────────────────────────────────────────────────────────────────
echo "\n== 3. Cada consumidor las pide con versión (caché segura) ==\n";

$consumidores = [
    'views/layouts/admin.php'                => ['vendor/bootstrap/bootstrap.min.css', 'vendor/bootstrap-icons/bootstrap-icons.min.css', 'vendor/fonts/inter.css'],
    'views/public/layout.php'                => ['vendor/bootstrap/bootstrap.min.css', 'vendor/fonts/inter.css'],
    'views/partials/editor-assets-head.php'  => ['vendor/codemirror/lib/codemirror.min.css', 'vendor/grapesjs/grapes.min.css'],
    'views/partials/editor-assets-body.php'  => ['vendor/codemirror/lib/codemirror.min.js', 'vendor/grapesjs/grapes.min.js'],
    'views/analytics/index.php'              => ['vendor/chartjs/chart.umd.min.js'],
    'views/security/dashboard.php'           => ['vendor/chartjs/chart.umd.min.js'],
];
foreach ($consumidores as $archivo => $recursos) {
    $contenido = (string) file_get_contents(ROOT_PATH . '/' . $archivo);
    foreach ($recursos as $recurso) {
        comprobar(basename($archivo) . ' pide ' . basename($recurso) . ' en local',
            str_contains($contenido, "asset_versioned('" . $recurso . "')"));
    }
}

echo "\nResultado: {$total} comprobaciones, {$fallos} fallos\n";

if ($fallos > 0) {
    exit(1);
}
