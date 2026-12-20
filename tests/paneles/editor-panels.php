<?php

declare(strict_types=1);

/**
 * Comprobación estática de los paneles laterales de builder y plantillas.
 *
 * Verifica que ambos editores arranquen con los paneles cerrados, que los
 * botones con nombre estén en la barra superior en el orden pedido y que el
 * estado accesible (aria-expanded, aria-hidden, inert) se mantenga.
 *
 * Uso: php tests/paneles/editor-panels.php
 *
 * @package Tests
 */

$root = dirname(__DIR__, 2);
$builder = (string) file_get_contents($root . '/views/pages/builder.php');
$template = (string) file_get_contents($root . '/views/templates/edit.php');

$failed = 0;
$total = 0;
$check = static function (string $name, bool $ok, string $detail = '') use (&$failed, &$total): void {
    $total++;
    if (!$ok) {
        $failed++;
    }
    echo ($ok ? '  OK    ' : '  FALLO ') . $name . ($ok || $detail === '' ? '' : ' -> ' . $detail) . "\n";
};

echo "== Builder: paneles cerrados al arrancar ==\n";
$check('aside izquierdo nace collapsed, oculto e inerte', (bool) preg_match('/<aside class="builder-left collapsed" id="builderLeft" aria-hidden="true" inert>/', $builder));
$check('aside derecho nace collapsed, oculto e inerte', (bool) preg_match('/<aside class="right-panel collapsed" id="rightPanel" aria-hidden="true" inert>/', $builder));
$check('estado inicial: leftSidebarOpen y rightPanelOpen en false', str_contains($builder, 'let leftSidebarOpen = false;') && str_contains($builder, 'let rightPanelOpen = false;'));

echo "\n== Builder: botones con nombre en la barra superior ==\n";
$check('hay un grupo topbar-panels antes de Recargar assets', (bool) preg_match('/<div class="topbar-panels".*?<\/div>\s*<button[^>]*reloadAssets\(\)/s', $builder));
$check('los cuatro botones tienen nombre visible y data-panel-toggle', substr_count($builder, 'class="btn-builder btn-ghost panel-toggle"') === 4 && substr_count($builder, 'data-panel-toggle=') === 4);
foreach (['tools' => 'Herramientas', 'config' => 'Configuración', 'seo' => 'SEO', 'comments' => 'Comentarios'] as $key => $label) {
    $check("botón «{$label}» con data-panel-toggle=\"{$key}\"", (bool) preg_match('/data-panel-toggle="' . $key . '"[^>]*>.*?<span class="btn-label">' . preg_quote($label, '/') . '<\/span>/s', $builder));
}
$check('ya no quedan botones icono sueltos para plegar paneles', !str_contains($builder, 'btn-toggle-left active') && !str_contains($builder, 'Mostrar/ocultar configuración y comentarios'));

echo "\n== Builder: panel derecho con Configuración, SEO y Comentarios ==\n";
$check('tres pestañas internas', preg_match_all('/class="right-tab(?:\s[^"]*)?"/', $builder) === 3 && str_contains($builder, 'data-right-tab="seo"'));
$check('tres paneles internos', preg_match_all('/class="right-pane(?:\s[^"]*)?"/', $builder) === 3 && str_contains($builder, 'data-right-pane="seo"'));
$seoPanePos = strpos($builder, 'data-right-pane="seo"');
$seoInputPos = strpos($builder, 'id="seoTitle"');
$check('los campos SEO viven en su propio panel, no dentro de Configuración', $seoPanePos !== false && $seoInputPos !== false && $seoInputPos > $seoPanePos);
$check('la función de pestañas reconoce SEO', str_contains($builder, "tab === 'seo'") && str_contains($builder, "bi bi-search"));
$check('toggleRightPanel acepta la pestaña destino y cierra si se repite', str_contains($builder, 'function toggleRightPanel(tab)') && str_contains($builder, 'rightPanelOpen && currentRightTab === requested'));
$check('los estados se sincronizan en los botones', str_contains($builder, 'function syncPanelButtons()') && str_contains($builder, "btn.setAttribute('aria-expanded'") && str_contains($builder, "left.toggleAttribute('inert'"));

echo "\n== Plantillas: paneles cerrados y botones antes de Versiones ==\n";
$check('aside izquierdo nace collapsed, oculto e inerte', (bool) preg_match('/<aside class="builder-left collapsed" id="builderLeft" aria-hidden="true" inert>/', $template));
$check('aside derecho nace collapsed, oculto e inerte', (bool) preg_match('/<aside class="right-panel collapsed" id="rightPanel" aria-hidden="true" inert>/', $template));
$check('estado inicial: leftOpen y rightOpen en false', str_contains($template, 'let leftOpen = false;') && str_contains($template, 'let rightOpen = false;'));
$check('hay un grupo topbar-panels antes de Versiones', (bool) preg_match('/<div class="topbar-panels".*?<\/div>\s*<\?php if \(!\$isNew\): \?>/s', $template));
$check('botones Herramientas y Configuración con nombre visible', substr_count($template, 'class="btn-builder btn-ghost panel-toggle"') === 2 && str_contains($template, '<span class="btn-label">Herramientas</span>') && str_contains($template, '<span class="btn-label">Configuración</span>'));
$check('ya no quedan botones icono sueltos para plegar paneles', !str_contains($template, 'id="toggleLeft" title="Mostrar/ocultar') && !str_contains($template, 'id="toggleRight" title="Mostrar/ocultar'));
$check('helper de apertura y cierre con inert y aria-hidden', str_contains($template, 'function setTemplatePanelOpen(kind, open)') && str_contains($template, "panel.toggleAttribute('inert', !open)") && str_contains($template, 'function syncPanelButtons()'));

echo "\nResultado: {$total} comprobaciones, {$failed} fallos\n";
exit($failed === 0 ? 0 : 1);
