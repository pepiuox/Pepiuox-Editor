<?php
/**
 * Activos CSS compartidos del editor visual (GrapesJS + CodeMirror).
 *
 * Lo incluyen views/pages/builder.php (editor de páginas) y
 * views/templates/edit.php (editor de plantillas) para que ambos usen
 * exactamente las mismas versiones, iconos y temas. Si una versión se sube,
 * se sube aquí una sola vez y los dos editores van juntos.
 *
 * Variables opcionales:
 *   $editorIncludeBootstrap (bool) Emite Bootstrap 5 en la página. El builder
 *                                  de páginas no lo necesita (su interfaz es
 *                                  propia); el editor de plantillas sí.
 *
 * @package Views\Partials
 */

$editorIncludeBootstrap = $editorIncludeBootstrap ?? true;
?>
<!-- Fuentes del sistema visual, servidas desde el propio proyecto.
     Inter (interfaz) y JetBrains Mono (código). Solo los subconjuntos latin y
     latin-ext. Ver public/assets/vendor/README.md. -->
<link rel="stylesheet" href="<?= e(asset_versioned('vendor/fonts/inter.css')) ?>">
<link rel="stylesheet" href="<?= e(asset_versioned('vendor/fonts/jetbrains-mono.css')) ?>">

<?php if ($editorIncludeBootstrap): ?>
<!-- Bootstrap 5 (solo interfaz de la página; el lienzo carga el suyo).
     Servido desde el propio proyecto, igual que en views/layouts/admin.php. -->
<link rel="stylesheet" href="<?= e(asset_versioned('vendor/bootstrap/bootstrap.min.css')) ?>">
<?php endif; ?>

<!-- Iconos: los bloques usan bootstrap-icons (`bi bi-*`), en local.
     Font Awesome estaba cargado pero NO se usa: no queda ni una clase `fa-*` en
     las vistas, los bloques ni los estilos. Se retiró con su hoja. -->
<link rel="stylesheet" href="<?= e(asset_versioned('vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">

<!-- GrapesJS (servido desde el propio proyecto: sin CDN ni dependencia de internet).
     Ver public/assets/vendor/grapesjs/README.md para versiones y procedencia. -->
<link rel="stylesheet" href="<?= e(asset_versioned('vendor/grapesjs/grapes.min.css')) ?>">

<!-- Biblioteca visual de bloques (tarjetas, buscador, categorías).
     Con `?v=` para que un cambio de estilos llegue sin recargar la caché. -->
<link rel="stylesheet" href="<?= e(asset_versioned('css/blocks-library.css')) ?>">

<!-- Geometría y acabado de los paneles nativos de GrapesJS (ancho del panel
     lateral, botones de barra, Campos de propiedades y gestor de estilos).
     Va después de GrapesJS y de blocks-library para poder ajustarlos. -->
<link rel="stylesheet" href="<?= e(asset_versioned('css/editor-grapesjs.css')) ?>">

<!-- CodeMirror 5 (local): núcleo, tema y pliegue de código -->
<link rel="stylesheet" href="<?= e(asset_versioned('vendor/codemirror/lib/codemirror.min.css')) ?>">
<link rel="stylesheet" href="<?= e(asset_versioned('vendor/codemirror/theme/dracula.min.css')) ?>">
<link rel="stylesheet" href="<?= e(asset_versioned('vendor/codemirror/addon/fold/foldgutter.min.css')) ?>">
