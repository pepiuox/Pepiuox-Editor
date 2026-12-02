<?php
/**
 * Activos JS compartidos del editor visual (GrapesJS + CodeMirror).
 *
 * Se incluye justo antes del script principal de cada editor. El orden importa:
 * CodeMirror (librería → modos → addons) y después GrapesJS (core → plugins).
 *
 * Versiones fijadas a propósito: con URLs sin versión, un release nuevo puede
 * cambiar la API y romper el editor sin que nadie toque el repo. El CSS de
 * assets-head y estos JS deben compartir versión.
 *
 * @package Views\Partials
 */
?>
<!-- CodeMirror 5 (local): núcleo → modos → complementos, en este orden. -->
<script src="<?= e(asset_versioned('vendor/codemirror/lib/codemirror.min.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/codemirror/mode/xml/xml.min.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/codemirror/mode/css/css.min.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/codemirror/mode/javascript/javascript.min.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/codemirror/mode/htmlmixed/htmlmixed.min.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/codemirror/mode/php/php.min.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/codemirror/mode/clike/clike.min.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/codemirror/addon/edit/matchbrackets.min.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/codemirror/addon/edit/closetag.min.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/codemirror/addon/edit/closebrackets.min.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/codemirror/addon/selection/active-line.min.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/codemirror/addon/fold/foldcode.min.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/codemirror/addon/fold/foldgutter.min.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/codemirror/addon/fold/brace-fold.min.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/codemirror/addon/fold/xml-fold.min.js')) ?>"></script>

<!-- GrapesJS y sus plugins, servidos desde el propio proyecto.
     Sin CDN: si jsDelivr falla o no hay internet, el editor sigue funcionando.
     Versiones y procedencia: public/assets/vendor/grapesjs/README.md.
     Todos son builds UMD y ninguno se autorregistra: EditorKit lee el global de
     cada uno y lo registra antes de inicializar. -->
<script src="<?= e(asset_versioned('vendor/grapesjs/grapes.min.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/grapesjs/blocks-basic.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/grapesjs/plugin-forms.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/grapesjs/tabs.min.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/grapesjs/custom-code.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/grapesjs/touch.min.js')) ?>"></script>
<script src="<?= e(asset_versioned('vendor/grapesjs/plugin-export.js')) ?>"></script>
<!-- `grapesjs-blocks-bootstrap5` NO se carga: sus tres versiones publicadas
     (0.2.26, 0.2.29 y 0.2.31) lanzan «Cannot set property defaults of #<o> which
     has only a getter» con GrapesJS 0.21.10 y dejan el editor sin arrancar. Es un
     paquete deprecado. Los bloques de Bootstrap 5 los pone la biblioteca propia
     (`public/assets/js/blocks/*.js`), con el mismo Bootstrap 5.3.3 del lienzo. -->

<!-- Contexto del sitio público que el lienzo debe imitar.
     Va ANTES de grapesjs-shared.js: EditorKit compone con esto las hojas del
     iframe. Los editores no tienen por qué saber de temas ni de rutas; preguntan
     aquí y reciben URLs ya resueltas.
     Si algo falla al leer la configuración, se degrada a «sin hoja de tema» y el
     editor sigue funcionando: perder el tema es molesto, quedarse sin builder no
     es aceptable. -->
<script nonce="<?= e(csp_nonce()) ?>">
window.EDITOR_CANVAS = <?php
try {
    echo json_encode(
        [
            // Sistema visual público: la misma hoja que publica el sitio.
            'siteCss'   => public_site_css_url(),
            // Hoja dinámica del tema (Configuración → Colores), acotada a
            // `body.public-site` y versionada por contenido.
            'themeCss'  => public_theme_css_url(),
            // Decide `data-bs-theme` en el <html> del iframe: sin esto Bootstrap
            // pinta en claro mientras el sitio publicado pinta en oscuro.
            'dark'      => public_is_dark(),
            // Hojas y scripts que comparte con el sitio publicado. Todo local: el
            // lienzo carga los mismos ficheros que la web pública, así que no hay
            // CDN de por medio ni diferencia de versión. Font Awesome no se carga
            // porque no se usa ninguna clase `fa-*`.
            'css'       => [
                'font'      => asset_versioned('vendor/fonts/inter.css'),
                'bootstrap' => asset_versioned('vendor/bootstrap/bootstrap.min.css'),
                'icons'     => asset_versioned('vendor/bootstrap-icons/bootstrap-icons.min.css'),
            ],
            'scripts'   => [
                asset_versioned('vendor/bootstrap/bootstrap.bundle.min.js'),
            ],
            // Token CSRF para las subidas del editor: GrapesJS sube por su cuenta
            // y sin token, y el servidor debe rechazarlo (ver EditorKit.uploadAssets).
            'csrf'      => \App\Core\CSRF::token(),
            // Clase que activa el tema dinámico dentro del lienzo.
            'bodyClass' => 'public-site',
        ],
        JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    );
} catch (\Throwable $e) {
    error_log('[EditorKit] Sin contexto público en el lienzo: ' . $e->getMessage());
    echo 'null';
}
?>;
</script>

<!-- Utilidades compartidas: lista de plugins, filtro contra el registro real,
     carga de ficheros de bloques y estilos/scripts del lienzo.
     Van con `?v=`: sin huella, un navegador con la copia antigua en caché pedía
     funciones que el fichero servido aún no tenía y el editor se quedaba sin
     bloques. -->
<script src="<?= e(asset_versioned('js/grapesjs-shared.js')) ?>"></script>

<!-- Biblioteca visual de bloques: normaliza categorías, retira duplicados y
     decora cada tarjeta con una miniatura real. Se engancha sola al terminar
     de cargar los bloques (ver EditorKit.loadBlockScripts). -->
<script src="<?= e(asset_versioned('js/blocks-library.js')) ?>"></script>
