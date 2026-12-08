<?php

declare(strict_types=1);

/**
 * Pinta vistas COMPLETAS del panel —layout incluido— para revisarlas en un
 * navegador a varios anchos, sin depender de una sesión iniciada.
 *
 *   php tests/paneles/vista.php
 *
 * Escribe un HTML por pantalla en `storage/preview/`:
 *
 *   admin-pages.html      lista de Páginas (tabla de 8 columnas + acciones)
 *   admin-create.html     formulario de página nueva
 *   admin-edit.html       editor de metadatos y SEO
 *   admin-dashboard.html  panel de inicio (métricas + tabla + actividad)
 *   admin-users.html      lista de Usuarios (tabla con acciones)
 *
 * Por qué existe: el panel solo se pinta con sesión iniciada, así que una
 * petición HTTP anónima nunca atraviesa `views/layouts/admin.php`. Esto usa el
 * mismo truco que `tests/paneles/menu.php` —sesión simulada con el primer Super
 * Admin real de la base— pero renderiza la página entera a través de
 * `View::render()`, que es quien aplica el layout.
 *
 * Los `<link>` y `<script>` que genera apuntan al servidor de desarrollo, así
 * que hay que levantarlo antes de abrir los archivos:
 *
 *   php -S 127.0.0.1:8899 -t public tests/dev-router.php
 *
 * El host y el puerto se pueden cambiar con PREVIEW_HOST y PREVIEW_PORT.
 *
 * @package Tests
 */

// El layout usa `asset()` y `url()`, que se construyen a partir de estas claves.
// Sin ellas, `config/paths.php` avisa por `SERVER_PORT` y genera un host roto.
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['HTTP_HOST']   = getenv('PREVIEW_HOST') ?: '127.0.0.1:8899';
$_SERVER['SERVER_PORT'] = getenv('PREVIEW_PORT') ?: '8899';
$_SERVER['REQUEST_URI'] ??= '/admin/pages';

require __DIR__ . '/../../config/paths.php';

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $path = APP_PATH . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($path)) {
            require_once $path;
        }
    }
});

require_once CONFIG_PATH . '/config.php';
require_once APP_PATH . '/Helpers/functions.php';

// ─────────────────────────────────────────────────────────────────────
// Sesión simulada con el primer Super Admin activo de la base.
// ─────────────────────────────────────────────────────────────────────
$pdo   = App\Core\Database::connection();
$admin = $pdo->query("SELECT * FROM users WHERE role = 'Super admin' AND is_active = 1 ORDER BY id ASC LIMIT 1")
    ->fetch(PDO::FETCH_ASSOC);

if (!$admin) {
    fwrite(STDERR, "No hay ningún Super admin en la base: no se puede simular la sesión.\n");
    exit(1);
}

$_SESSION['user_id']   = (int) $admin['id'];
$_SESSION['user_role'] = (string) $admin['role'];

$dir = dirname(__DIR__, 2) . '/storage/preview';
if (!is_dir($dir)) {
    mkdir($dir, 0775, true);
}

/**
 * Renderiza una vista con el layout del panel y la guarda.
 *
 * @param string               $archivo Nombre del HTML de salida.
 * @param string               $uri     URI simulada (decide qué entrada del menú se enciende).
 * @param string               $vista   Vista a renderizar (notación con puntos).
 * @param array<string, mixed> $datos   Variables que espera la vista.
 */
$pintar = static function (string $archivo, string $uri, string $vista, array $datos) use ($dir): void {
    $_SERVER['REQUEST_URI'] = $uri;

    try {
        $html = App\Core\View::render($vista, $datos);
    } catch (Throwable $e) {
        fwrite(STDERR, "FALLO {$vista}: {$e->getMessage()}\n");
        return;
    }

    file_put_contents($dir . '/' . $archivo, $html);

    $aviso = preg_match('/(?<![A-Za-z])(Warning|Fatal error|Notice|Deprecated|Parse error):/', $html)
        ? '  ← OJO: hay avisos de PHP en la salida'
        : '';

    printf("  %-24s %-22s %8s bytes%s\n", $archivo, $vista, number_format(strlen($html)), $aviso);
};

$paginas   = App\Models\Page::all();
$primeraId = (int) ($paginas[0]['id'] ?? 0);

echo "== Vistas del panel (layout incluido) ==\n";

$pintar(
    'admin-pages.html',
    '/admin/pages',
    'pages.index',
    ['pages' => $paginas, 'status' => null]
);

$pintar(
    'admin-create.html',
    '/admin/pages/create',
    'pages.create',
    ['templates' => App\Models\Template::allActive(), 'pages' => $paginas]
);

if ($primeraId > 0) {
    // `MenuService` y `ActivityLoggerService` piden la clase `Database`, no el
    // PDO suelto que devuelve `Database::connection()`.
    $db = new App\Core\Database();

    $pintar(
        'admin-edit.html',
        '/admin/pages/' . $primeraId . '/edit',
        'pages.edit',
        [
            'page'      => App\Models\Page::find($primeraId),
            'templates' => App\Models\Template::allActive(),
            'pages'     => $paginas,
            'seo'       => App\Models\MetaTag::forPage($primeraId),
            'menus'     => (new App\Services\MenuService($db, new App\Services\ActivityLoggerService($db)))->listMenus(),
            'versions'  => [],
        ]
    );
} else {
    echo "  (sin páginas en la base: se omite admin-edit.html)\n";
}

$pintar(
    'admin-dashboard.html',
    '/admin',
    'dashboard.index',
    [
        'stats' => [
            'users'        => (int) App\Core\Database::fetch("SELECT COUNT(*) AS c FROM users")['c'],
            'pages'        => (int) App\Core\Database::fetch("SELECT COUNT(*) AS c FROM pages")['c'],
            'published'    => (int) App\Core\Database::fetch("SELECT COUNT(*) AS c FROM pages WHERE status='published'")['c'],
            'drafts'       => (int) App\Core\Database::fetch("SELECT COUNT(*) AS c FROM pages WHERE status='draft'")['c'],
            'templates'    => (int) App\Core\Database::fetch("SELECT COUNT(*) AS c FROM templates")['c'],
            'logins_today' => 0,
        ],
        'recentPages' => App\Core\Database::fetchAll(
            "SELECT p.id, p.title, p.status, p.updated_at, u.username
               FROM pages p LEFT JOIN users u ON u.id = p.user_id
              ORDER BY p.updated_at DESC LIMIT 6"
        ),
        'recentActivity' => App\Core\Database::fetchAll(
            "SELECT a.*, u.username FROM activity_log a LEFT JOIN users u ON u.id = a.user_id
              ORDER BY a.created_at DESC LIMIT 10"
        ),
    ]
);

$pintar(
    'admin-users.html',
    '/admin/users',
    'users.index',
    ['users' => App\Models\User::all()]
);

echo "\nCarpeta: storage/preview/\n";
echo "Recuerda tener el servidor levantado:\n";
echo "  php -S {$_SERVER['HTTP_HOST']} -t public tests/dev-router.php\n";
