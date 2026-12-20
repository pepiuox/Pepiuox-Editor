<?php

declare(strict_types=1);

/**
 * Comprobación estática de la navegación de Configuración del Sistema.
 *
 * No necesita base de datos ni navegador: verifica que las once pestañas estén
 * repartidas en los dos grupos, que la vista no vuelva a una fila única sin
 * salto y que el teclado tenga soporte en el script de la pantalla.
 *
 * Uso: php tests/paneles/settings-tabs.php
 *
 * @package Tests
 */

$root = dirname(__DIR__, 2);
$view = (string) file_get_contents($root . '/views/settings/index.php');
$js   = (string) file_get_contents($root . '/public/assets/js/settings-public.js');

$failed = 0;
$total  = 0;
$check  = static function (string $name, bool $ok, string $detail = '') use (&$failed, &$total): void {
    $total++;
    if (!$ok) {
        $failed++;
    }
    echo ($ok ? '  OK    ' : '  FALLO ') . $name . ($ok || $detail === '' ? '' : ' -> ' . $detail) . "\n";
};

echo "== Navegación de Configuración ==\n";

$expected = ['general', 'seo', 'cache', 'mail', 'identity', 'logos', 'favicon', 'themes', 'colors', 'css', 'preview'];
$groupBlock = '';
if (preg_match('/\$tabGroups\s*=\s*\[(.*?)\n\];/s', $view, $groupMatch)) {
    $groupBlock = $groupMatch[1];
}
preg_match_all("/'tabs'\s*=>\s*\[([^\]]*)\]/", $groupBlock, $groupLists);
$found = [];
foreach ($groupLists[1] as $list) {
    preg_match_all("/'([a-z]+)'/", $list, $ids);
    $found = array_merge($found, $ids[1]);
}
$check('las once pestañas están exactamente una vez', $found === $expected, implode(',', $found));
$check('hay dos grupos: Sistema y Web pública', substr_count($groupBlock, "'label' =>") === 2 && str_contains($groupBlock, "'Sistema'") && str_contains($groupBlock, "'Web pública'") && substr_count($view, 'class="ppf-tab-group"') === 1);
$check('la fila única antigua ya no existe', !str_contains($view, '<ul class="nav-tabs'));
$check('la lista de pestañas usa cuadrícula auto-fit', str_contains($view, '.ppf-tab-list{display:grid;grid-template-columns:repeat(auto-fit,minmax(138px,1fr));gap:.5rem}'));
$check('el botón de pestaña imprime icono y etiqueta desde el bucle', substr_count($view, 'class="ppf-tab-icon"') === 1 && substr_count($view, 'class="ppf-tab-label"') === 1 && str_contains($view, 'id="tabbtn-<?= e($id) ?>"'));
$check('la cabecera agrupa título y acciones por separado', str_contains($view, 'class="ppf-header-text"') && str_contains($view, 'class="ppf-header-actions"'));

echo "\n== Teclado y foco ==\n";
$check('solo la pestaña activa entra en el orden de Tab', str_contains($js, 'button.tabIndex = isActive ? 0 : -1'));
$check('flechas, Inicio y Fin cambian de pestaña', str_contains($js, 'ArrowRight: index + 1') && str_contains($js, 'ArrowLeft: index - 1') && str_contains($js, 'Home: 0') && str_contains($js, 'End: tabButtons.length - 1'));
$check('la pestaña enfocada recibe el foco tras navegar', str_contains($js, 'next.focus()'));
$check('el panel activo se anuncia con aria-selected', str_contains($view, 'aria-selected=') && str_contains($view, 'role="tabpanel"'));

echo "\n== Texto de ayuda del CSS personalizado ==\n";
$check('la ayuda menciona la web pública y el lienzo de GrapesJS', str_contains($view, 'lienzo de GrapesJS') && str_contains($view, 'web pública'));
$check('la ayuda explica el acotado de :root', str_contains($view, ':root { --mi-color') && str_contains($view, 'body.public-site'));

echo "\nResultado: {$total} comprobaciones, {$failed} fallos\n";
exit($failed === 0 ? 0 : 1);
