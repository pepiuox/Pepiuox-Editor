<?php
/**
 * Layout público para páginas del sitio.
 *
 * Variables esperadas (las entrega PublicController):
 *   $page    array  título, descripción y slug de la página
 *   $menu    array  árbol de menú para PageRenderer::renderMenuHtml()
 *   $content string HTML ya construido de la página
 *   $appName string Nombre de la aplicación (opcional)
 *   $authUser array|null Usuario en sesión (opcional)
 */

use App\Core\Auth;
use App\Services\PageRenderer;
use App\Services\SiteSettings;

// Metadatos: la página manda; si no trae, se usan los valores por defecto de
// Configuración → SEO (y, en última instancia, el nombre y la descripción del
// sitio). El título se compone aquí y se escapa una sola vez.
$pageTitleRaw    = (string) ($page['title'] ?? '');
$pageDescRaw     = (string) ($page['description'] ?? '');
$pageSlug        = (string) ($page['slug'] ?? '');
$pageTitle       = e(SiteSettings::titleFor($pageTitleRaw));
$pageDescription = SiteSettings::descriptionFor($pageDescRaw);
$siteLanguage    = SiteSettings::language();

// Nombre del sitio: llega del controlador (que lo lee de Configuración); si
// faltase, se resuelve aquí con la misma regla.
$appName = trim((string) ($appName ?? '')) !== '' ? trim((string) $appName) : SiteSettings::name();

// Marca en dos tonos: primera palabra neutra, resto en acento.
$brandParts = preg_split('/\s+/', $appName, 2) ?: [];
$brandFirst = $brandParts[0] ?? $appName;
$brandRest  = $brandParts[1] ?? '';

// Estado de sesión. Con sesión: acceso al panel. Sin sesión: ingreso y registro.
$isLoggedIn = Auth::check();
$authUser   = $authUser ?? ($isLoggedIn ? Auth::user() : null);

$userName = (string) ($authUser['username'] ?? $authUser['email'] ?? 'Mi cuenta');
$userRole = (string) ($authUser['role'] ?? \App\Core\Session::get('user_role') ?? 'Usuario');
$userInitial = function_exists('mb_substr') ? mb_substr($userName, 0, 1) : substr($userName, 0, 1);
$userInitial = strtoupper($userInitial !== '' ? $userInitial : 'U');

// ── Las tres piezas sueltas de la página ───────────────────────────────────
//
// El controlador entrega el HTML por un lado y el CSS, el JS y el PHP por otro.
// Aquí se decide dónde va cada una, porque este archivo es el único que conoce
// el documento completo:
//
//   CSS  → un `<style>` propio dentro de `<head>`  (antes iba en el `<body>`)
//   PHP  → justo debajo de <body>                  (lo ejecuta PagePhpSnippet)
//   JS   → un `<script>` propio al final de `<body>`
//
// Si una pieza viene vacía, no se imprime nada: ni `<style>` ni `<script>` ni
// hueco. Un bloque vacío en el documento es una etiqueta que no aporta y que
// además puede confundir al siguiente que lea el HTML.
$pageCss = trim((string) ($pageCss ?? ''));
$pageJs  = trim((string) ($pageJs ?? ''));
$pagePhp = (string) ($pagePhp ?? '');

// El pie compuesto con el constructor visual también trae HTML, CSS y JS. Se
// resuelve aquí, antes de imprimir el `<head>`, para que su hoja pueda viajar
// con la de la página y no quedarse en mitad del cuerpo. El pie por campos no
// trae nada de esto: en ese caso las variables siguen vacías.
$footer     = \App\Services\FooterContentService::all();
$pieFooter  = null;

if (\App\Services\FooterContentService::usesBuilder()) {
    $pie        = \App\Services\FooterContentService::builder();
    $pieFooter  = (new PageRenderer())->pageAssets([
        'id'          => 0,
        'slug'        => 'footer',
        'title'       => 'Pie de página',
        'description' => '',
        'content_html' => $pie['html'],
        'content_css'  => $pie['css'],
        'content_js'   => $pie['js'],
    ]);

    $pageCss = trim($pageCss . "\n" . $pieFooter['css']);
    $pageJs  = trim($pageJs . "\n" . $pieFooter['js']);
}
?>
<!DOCTYPE html>
<html lang="<?= e($siteLanguage) ?>" data-bs-theme="<?= \App\Services\PublicThemeService::isDark() ? 'dark' : 'light' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?></title>
    <?php if ($pageDescription !== ''): ?>
    <meta name="description" content="<?= e($pageDescription) ?>">
    <?php endif; ?>
    <meta property="og:site_name" content="<?= e($appName) ?>">
    <?php if ($pageDescription !== ''): ?>
    <meta property="og:description" content="<?= e($pageDescription) ?>">
    <?php endif; ?>

    <?php
    // Favicon gestionado desde Configuración → Favicon. Sólo se emiten las
    // etiquetas de los archivos que existen de verdad (más el manifiesto).
    $faviconTags = \App\Services\PublicThemeService::faviconTags();
    ?>
    <?php if ($faviconTags !== ''): ?>
    <?= $faviconTags ?>
    <?php endif; ?>

    <?php
    // Medición externa y verificaciones de propiedad (Google, Yandex, Bing…).
    // El servicio solo emite los identificadores que pasan su patrón; si no hay
    // ninguno configurado devuelve cadena vacía y aquí no se imprime nada.
    $analyticsTags = \App\Services\AnalyticsProvidersService::headTags();
    ?>
    <?php if ($analyticsTags !== ''): ?>
    <!-- Analítica y verificación de propiedad -->
    <?= $analyticsTags ?>
    <?php endif; ?>

    <!-- Bootstrap 5 e iconos, servidos desde el propio proyecto: la web pública
         no depende de ningún CDN. El lienzo del builder carga estos mismos
         ficheros, así que lo que se edita se ve como se publica. -->
    <link href="<?= e(asset_versioned('vendor/bootstrap/bootstrap.min.css')) ?>" rel="stylesheet">
    <link href="<?= e(asset_versioned('vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>" rel="stylesheet">

    <!-- Fuente del sistema, servida desde el propio proyecto. `public-site.css`
         declara `Inter` como primera familia; sin esta hoja el navegador dibujaría
         la página con la fuente del sistema. -->
    <link rel="stylesheet" href="<?= e(asset_versioned('vendor/fonts/inter.css')) ?>">

    <!-- Estilos del sistema -->
    <?php
    // Estilos del sistema público. Viven en una hoja aparte (public-site.css)
    // por dos motivos: el navegador la cachea entre páginas y el lienzo del
    // builder carga esa misma URL dentro del iframe, así que lo que se edita se
    // ve como se publica. Una copia dentro de la vista se desincronizaría.
    ?>
    <link rel="stylesheet" href="<?= e(public_site_css_url()) ?>">

    <?php
    // Hoja de estilos de la personalización pública (Configuración → Colores).
    // Va DESPUÉS del <style> base a propósito: así los tokens configurados
    // ganan tanto por orden como por especificidad (`body.public-site`).
    // El layout del panel no incluye esta hoja en ningún caso.
    ?>
    <link rel="stylesheet" href="<?= e(public_theme_css_url()) ?>">

    <?php
    // CSS de la página (y del pie, si se compuso con el constructor). Su propia
    // etiqueta `<style>`, dentro del `<head>` y después de todo lo del sistema:
    // la página manda sobre el tema, igual que cuando la hoja viajaba al final
    // del documento. Si no hay CSS, no se imprime la etiqueta.
    ?>
    <?php if ($pageCss !== ''): ?>
    <style id="page-css"><?= $pageCss ?></style>
    <?php endif; ?>
</head>
<body class="public-site">
    <?php
    // PHP de la página, justo debajo de <body>. Se ejecuta antes que el resto
    // del marcado, así que lo que imprima queda al principio del cuerpo y sus
    // variables pueden afectar a lo que venga después. `PagePhpSnippet` lo
    // envuelve en búfer, registra los errores en el log y no los muestra al
    // visitante. Interruptor del dueño: `public_page_php` en config/config.php.
    // Sin PHP guardado no se ejecuta nada.
    ?>
    <?php if (trim($pagePhp) !== ''): ?>
    <?= \App\Services\PagePhpSnippet::render($pagePhp, (string) ($pageSlug ?? '')) ?>
    <?php endif; ?>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-main sticky-top" id="siteNav" aria-label="Navegación principal">
        <div class="container">
            <a class="navbar-brand" href="<?= url('/') ?>" aria-label="<?= e($appName) ?> · Inicio">
                <?php
                // Logo del header servido con <picture>: el navegador elige la
                // variante por tamaño de pantalla (y por preferencia de color)
                // sin JavaScript ni descargas de más.
                $logoDesktop = public_logo('logo_desktop', 'logo_header');
                $logoTablet  = public_logo('logo_tablet');
                $logoMobile  = public_logo('logo_mobile');
                $logoDark    = public_logo('logo_dark');
                $logoLight   = public_logo('logo_light');
                $logoAlt     = public_logo_alt();
                ?>
                <?php if ($logoDesktop !== null): ?>
                <picture class="brand-picture">
                    <?php
                    // Orden deliberado: primero los tamaños y después la
                    // preferencia de color. `<picture>` se queda con la PRIMERA
                    // <source> que coincide, así que si las de esquema fueran
                    // antes, un móvil en modo oscuro recibiría siempre el logo
                    // de escritorio oscuro en vez de su variante de tamaño.
                    ?>
                    <?php if ($logoMobile !== null): ?>
                    <source media="(max-width: 575.98px)" srcset="<?= e($logoMobile) ?>">
                    <?php endif; ?>
                    <?php if ($logoTablet !== null): ?>
                    <source media="(max-width: 991.98px)" srcset="<?= e($logoTablet) ?>">
                    <?php endif; ?>
                    <?php if ($logoDark !== null): ?>
                    <source media="(prefers-color-scheme: dark)" srcset="<?= e($logoDark) ?>">
                    <?php endif; ?>
                    <?php if ($logoLight !== null): ?>
                    <source media="(prefers-color-scheme: light)" srcset="<?= e($logoLight) ?>">
                    <?php endif; ?>
                    <img class="brand-logo" src="<?= e($logoDesktop) ?>" alt="<?= e($logoAlt) ?>">
                </picture>
                <?php else: ?>
                <span class="brand-mark" aria-hidden="true"><i class="bi bi-layers-fill"></i></span>
                <span class="brand-word"><?= e($brandFirst) ?><?php if ($brandRest !== ''): ?><span class="brand-accent"> <?= e($brandRest) ?></span><?php endif; ?></span>
                <?php endif; ?>
            </a>

            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse"
                    data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false"
                    aria-label="Abrir o cerrar el menú">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="mainNav">
                <?php
                // Logo del menú principal. Sólo se pinta cuando el administrador
                // ha configurado uno: si no existe, el bloque entero desaparece y
                // el menú queda exactamente como estaba.
                $logoMenu = public_logo('logo_menu');
                ?>
                <?php if ($logoMenu !== null): ?>
                <div class="menu-brand d-lg-none">
                    <img class="brand-logo brand-logo--menu" src="<?= e($logoMenu) ?>" alt="<?= e(public_logo_alt()) ?>">
                </div>
                <?php endif; ?>

                <?= (new PageRenderer())->renderMenuHtml($menu ?? []) ?>

                <!-- Acciones según el estado de sesión -->
                <div class="nav-actions">
                    <?php if ($isLoggedIn): ?>
                        <a class="user-chip" href="<?= url('admin/profile') ?>"
                           title="Ir a mi perfil" aria-label="Mi perfil: <?= e($userName) ?>">
                            <span class="avatar" aria-hidden="true"><?= e($userInitial) ?></span>
                            <span class="user-meta">
                                <span class="user-name"><?= e($userName) ?></span>
                                <span class="user-role"><?= e($userRole) ?></span>
                            </span>
                        </a>
                        <a class="btn btn-accent nav-btn" href="<?= url('admin') ?>">
                            <i class="bi bi-speedometer2" aria-hidden="true"></i><span>Panel Admin</span>
                        </a>
                        <a class="btn btn-nav-icon" href="<?= url('logout') ?>"
                           title="Cerrar sesión" aria-label="Cerrar sesión">
                            <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                        </a>
                    <?php else: ?>
                        <a class="btn btn-nav-ghost nav-btn" href="<?= url('login') ?>">
                            <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i><span>Iniciar sesión</span>
                        </a>
                        <a class="btn btn-accent nav-btn" href="<?= url('register') ?>">
                            <i class="bi bi-person-plus" aria-hidden="true"></i><span>Crear cuenta</span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </nav>

    <!-- Contenido principal -->
    <main>
        <?= $content ?>
    </main>

    <!-- Footer -->
    <?php
    // El contenido del pie (`$footer`) ya está resuelto arriba, junto con las
    // piezas del constructor visual, porque su CSS tiene que llegar al `<head>`.

    // Marcadores del copyright: se sustituyen al pintar para que el texto
    // guardado siga siendo legible y no se quede con un año viejo.
    $copyright = str_replace(
        ['{year}', '{site}'],
        [date('Y'), (string) $appName],
        (string) ($footer['copyright'] ?? '')
    );
    ?>
    <footer class="footer">
        <div class="container">
            <?php if ($pieFooter !== null): ?>
                <?php
                // Pie compuesto con el constructor visual. El HTML viene ya
                // saneado por `PageRenderer::pageAssets()` (el mismo saneador
                // que las páginas): el editor no debe poder inyectar scripts a
                // mano. Su CSS y su JS se imprimen en el `<head>` y al final del
                // `<body>`, no aquí.
                ?>
                <div class="page-content" data-page-id="0" data-page-slug="footer">
                    <div class="page-body"><?= $pieFooter['html'] ?></div>
                </div>
            <?php else: ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <?php $logoFooter = public_logo('logo_footer', 'logo_desktop', 'logo_header'); ?>
                    <h5 class="fw-bold mb-3">
                        <?php if ($logoFooter !== null): ?>
                            <img class="brand-logo brand-logo--footer" src="<?= e($logoFooter) ?>" alt="<?= e(public_logo_alt()) ?>">
                        <?php else: ?>
                            <i class="bi bi-layers-fill me-2" style="color: var(--accent);"></i>
                            <?= e($appName) ?>
                        <?php endif; ?>
                    </h5>
                    <?php if (($footer['about'] ?? '') !== ''): ?>
                        <p class="text-muted small"><?= e((string) $footer['about']) ?></p>
                    <?php endif; ?>
                </div>

                <?php foreach (($footer['columns'] ?? []) as $columna): ?>
                    <div class="col-lg-2 col-6">
                        <h6 class="text-uppercase small fw-bold mb-3" style="color: var(--text-muted);">
                            <?= e((string) $columna['title']) ?>
                        </h6>
                        <ul class="list-unstyled small">
                            <?php foreach ($columna['links'] as $enlace): ?>
                                <?php
                                // `LinkGuard` ya garantizó que el destino es una ruta interna o una URL
                                // http(s). Las internas pasan por `url()` para que la instalación
                                // funcione igual en la raíz del dominio o en un subdirectorio.
                                $destino = (string) $enlace['href'];
                                $destino = str_starts_with($destino, 'http')
                                    ? $destino
                                    : url(ltrim($destino, '/'));
                                ?>
                                <li><a href="<?= e($destino) ?>"><?= e((string) $enlace['label']) ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>

                <?php if (!empty($footer['show_contact'])): ?>
                    <div class="col-lg-4">
                        <h6 class="text-uppercase small fw-bold mb-3" style="color: var(--text-muted);">
                            <?= e((string) $footer['contact_title']) ?>
                        </h6>
                        <?php if (($footer['contact_email'] ?? '') !== ''): ?>
                            <p class="small text-muted mb-1">
                                <a href="mailto:<?= e((string) $footer['contact_email']) ?>"><?= e((string) $footer['contact_email']) ?></a>
                            </p>
                        <?php endif; ?>
                        <?php if (($footer['contact_note'] ?? '') !== ''): ?>
                            <p class="small text-muted mb-0"><?= e((string) $footer['contact_note']) ?></p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
            <hr style="border-color: var(--border-color); margin: 2rem 0 1rem;">
            <?php if ($copyright !== ''): ?>
                <p class="text-center small text-muted mb-0"><?= e($copyright) ?></p>
            <?php endif; ?>
            <?php endif; /* fin del pie por campos */ ?>
        </div>
    </footer>

    <!-- Bootstrap JS (local, el mismo que usa el lienzo del builder) -->
    <script src="<?= e(asset_versioned('vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>

    <!-- Script del menú -->
    <script nonce="<?= e(csp_nonce()) ?>">
        document.addEventListener('DOMContentLoaded', () => {
            'use strict';

            const isDesktop = () => window.matchMedia('(min-width: 992px)').matches;

            const closeAllSubmenus = (root = document) => {
                root.querySelectorAll('.dropdown-menu.show').forEach(menu => {
                    menu.classList.remove('show');
                });
                root.querySelectorAll('.menu-caret').forEach(button => {
                    button.setAttribute('aria-expanded', 'false');
                });
            };

            const closeSiblings = (currentLi) => {
                const parent = currentLi.parentElement;
                if (!parent) return;

                Array.from(parent.children).forEach(sibling => {
                    if (sibling === currentLi) return;

                    sibling.querySelectorAll('.dropdown-menu.show').forEach(menu => {
                        menu.classList.remove('show');
                    });
                    sibling.querySelectorAll('.menu-caret').forEach(button => {
                        button.setAttribute('aria-expanded', 'false');
                    });
                });
            };

            // Flechas para abrir/cerrar submenus
            document.querySelectorAll('.menu-caret').forEach(button => {
                button.addEventListener('click', function(event) {
                    event.preventDefault();
                    event.stopPropagation();

                    if (isDesktop()) return;

                    const li = this.closest('li.has-submenu');
                    if (!li) return;

                    const menu = li.querySelector(':scope > .dropdown-menu');
                    if (!menu) return;

                    const wasOpen = menu.classList.contains('show');
                    closeSiblings(li);
                    menu.classList.toggle('show', !wasOpen);
                    this.setAttribute('aria-expanded', String(!wasOpen));
                });
            });

            // Cerrar menús al hacer click fuera
            document.addEventListener('click', function(event) {
                if (isDesktop()) return;

                if (!event.target.closest('li.has-submenu')) {
                    closeAllSubmenus();
                }
            });

            // Cerrar menús al hacer click en un enlace
            document.querySelectorAll('.split-link, a.dropdown-item').forEach(link => {
                link.addEventListener('click', () => {
                    if (!isDesktop()) {
                        closeAllSubmenus();
                    }
                });
            });

            // Cerrar submenus cuando el navbar colapsa
            document.querySelectorAll('.navbar-collapse').forEach(collapse => {
                collapse.addEventListener('hidden.bs.collapse', () => {
                    closeAllSubmenus(collapse);
                });
            });

            // Limpiar estados móviles al cambiar tamaño
            let resizeTimer = null;
            window.addEventListener('resize', () => {
                clearTimeout(resizeTimer);
                resizeTimer = setTimeout(() => {
                    if (isDesktop()) {
                        closeAllSubmenus();
                    }
                }, 150);
            });

            // Elevación de la navbar al desplazar
            const nav = document.getElementById('siteNav');
            if (nav) {
                const syncNavShadow = () => {
                    nav.classList.toggle('is-scrolled', window.scrollY > 8);
                };
                syncNavShadow();
                window.addEventListener('scroll', syncNavShadow, { passive: true });
            }
        });
    </script>

    <?php
    // Aviso de cookies. El parcial decide solo si hace falta: únicamente se
    // pinta cuando hay proveedores de medición con cookies y el visitante aún
    // no ha decidido.
    include VIEWS_PATH . '/partials/cookie-banner.php';
    ?>

    <?php
    // JavaScript de la página (y del pie compuesto). Su propia etiqueta
    // `<script>`, la última del documento, justo antes de `</body>`: aquí el DOM
    // ya está completo, así que no hace falta envolverlo en `DOMContentLoaded`
    // ni adelantar código que consulta elementos. Si la página no tiene JS, no
    // se imprime la etiqueta.
    ?>
    <?php if ($pageJs !== ''): ?>
    <script nonce="<?= e(csp_nonce()) ?>" id="page-js"><?= $pageJs ?></script>
    <?php endif; ?>
</body>
</html>
