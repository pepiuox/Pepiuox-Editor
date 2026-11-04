<?php
/**
 * Portada comercial de la plataforma.
 *
 * Se renderiza dentro de `views/public/layout.php`, que ya aporta la cabecera
 * (logotipo, nombre del sitio, menú y botón de acceso) y el pie. Esta vista
 * aporta solo las secciones centrales: hero, presentación, funciones,
 * especificaciones, beneficios y galería.
 *
 * Contrato de entrada:
 *   $landing array  Contenido resuelto por App\Services\LandingContentService::all()
 *
 * Reglas que cumple esta vista:
 *  - No fija colores literales: usa los tokens `--bg-main`, `--bg-card`,
 *    `--text-main`, `--text-muted`, `--accent` y `--border-color` que
 *    `PublicThemeService` calcula para cumplir contraste AA. Cambiar el tema en
 *    el panel no puede dejar la portada ilegible.
 *  - Todo texto se escapa con `e()`. El contenido es editable desde el panel y
 *    la portada no debe convertirse en un inyector de HTML.
 *  - Respeta `prefers-reduced-motion`: sin animaciones de entrada si el sistema
 *    lo pide.
 *  - Los identificadores de sección son estables (`#inicio`,
 *    `#presentacion`, `#caracteristicas`, `#especificaciones`, `#beneficios`,
 *    `#experiencia`) porque los enlaces de los botones apuntan a ellos.
 *  - Esta vista **no** trae CSS: su hoja vive en `views/public/landing_styles.php`
 *    y el layout la imprime en el `<head>`. Un `<style>` aquí acabaría dentro del
 *    `<body>`, que es justo lo que el layout público evita.
 *
 * @package PePiuoX\Editor\Views
 * @since   2026-10-31
 */

$sections = $landing['sections'] ?? [];
$hero     = $landing['hero_cta_primary'] ?? ['label' => 'Entrar al sistema', 'href' => '/login'];
$heroAlt  = $landing['hero_cta_secondary'] ?? ['label' => 'Ver funciones', 'href' => '#caracteristicas'];
?>

<!-- ── 1. Hero ─────────────────────────────────────────────────────── -->
<section class="landing-hero" id="inicio">
    <div class="container">
        <div class="row align-items-center g-5">
            <div class="col-lg-6">
                <p class="landing-kicker">
                    <i class="bi bi-stars" aria-hidden="true"></i>
                    <?= e($landing['hero_kicker']) ?>
                </p>
                <h1 class="landing-title"><?= e($landing['hero_title']) ?></h1>
                <p class="landing-subtitle"><?= e($landing['hero_subtitle']) ?></p>
                <p class="landing-description"><?= e($landing['hero_description']) ?></p>
                <div class="landing-actions">
                    <a class="landing-btn landing-btn-primary" href="<?= e($hero['href']) ?>">
                        <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>
                        <?= e($hero['label']) ?>
                    </a>
                    <a class="landing-btn landing-btn-ghost" href="<?= e($heroAlt['href']) ?>">
                        <i class="bi bi-grid-1x2" aria-hidden="true"></i>
                        <?= e($heroAlt['label']) ?>
                    </a>
                </div>
            </div>
            <div class="col-lg-6">
                <?php if ($landing['hero_image'] !== ''): ?>
                    <img class="landing-mockup"
                         src="<?= e($landing['hero_image']) ?>"
                         alt="Captura del panel de administración de <?= e($appName) ?>"
                         loading="eager" decoding="async">
                <?php else: ?>
                    <div class="landing-mockup" role="img"
                         aria-label="Representación del panel de administración: barra superior, menú lateral y tarjetas de contenido">
                        <div class="landing-mockup-bar">
                            <span class="landing-mockup-dot"></span>
                            <span class="landing-mockup-dot"></span>
                            <span class="landing-mockup-dot"></span>
                        </div>
                        <div class="landing-mockup-body">
                            <div class="landing-mockup-side">
                                <span class="landing-mockup-line is-accent"></span>
                                <span class="landing-mockup-line"></span>
                                <span class="landing-mockup-line"></span>
                                <span class="landing-mockup-line"></span>
                                <span class="landing-mockup-line"></span>
                            </div>
                            <div class="landing-mockup-main">
                                <div class="landing-mockup-card is-wide"></div>
                                <div class="landing-mockup-card"></div>
                                <div class="landing-mockup-card"></div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- ── 2. Presentación ────────────────────────────────────────────── -->
<section class="landing-section" id="presentacion">
    <div class="container">
        <h2 class="landing-section-title"><?= e($sections['presentation']['title'] ?? 'Qué es') ?></h2>
        <div class="row g-3 mt-1">
            <div class="col-md-4">
                <div class="landing-card">
                    <span class="landing-card-icon"><i class="bi bi-exclamation-diamond" aria-hidden="true"></i></span>
                    <h3 class="landing-card-title">El problema</h3>
                    <p class="landing-card-text"><?= e($sections['presentation']['problem'] ?? '') ?></p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="landing-card">
                    <span class="landing-card-icon"><i class="bi bi-people" aria-hidden="true"></i></span>
                    <h3 class="landing-card-title">Para quién es</h3>
                    <p class="landing-card-text"><?= e($sections['presentation']['audience'] ?? '') ?></p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="landing-card">
                    <span class="landing-card-icon"><i class="bi bi-check2-circle" aria-hidden="true"></i></span>
                    <h3 class="landing-card-title">Qué aporta</h3>
                    <p class="landing-card-text"><?= e($sections['presentation']['advantages'] ?? '') ?></p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ── 3. Características ─────────────────────────────────────────── -->
<section class="landing-section" id="caracteristicas">
    <div class="container">
        <h2 class="landing-section-title"><?= e($sections['features']['title'] ?? 'Funciones') ?></h2>
        <p class="landing-section-intro"><?= e($sections['features']['intro'] ?? '') ?></p>

        <?php if ($landing['features'] === []): ?>
            <div class="landing-empty">
                <i class="bi bi-card-list" aria-hidden="true"></i>
                Todavía no hay tarjetas de funciones. Se añaden desde Configuración → Portada.
            </div>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($landing['features'] as $feature): ?>
                    <div class="col-sm-6 col-lg-3">
                        <article class="landing-card">
                            <span class="landing-card-icon">
                                <i class="bi <?= e($feature['icon']) ?>" aria-hidden="true"></i>
                            </span>
                            <h3 class="landing-card-title"><?= e($feature['title']) ?></h3>
                            <p class="landing-card-text"><?= e($feature['description']) ?></p>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- ── 4. Beneficios ──────────────────────────────────────────────────
     Va antes que las especificaciones a propósito: primero qué cambia para
     quien lo usa, después cómo está hecho por dentro. ─────────────────── -->
<section class="landing-section" id="beneficios">
    <div class="container">
        <h2 class="landing-section-title"><?= e($sections['benefits']['title'] ?? 'Beneficios') ?></h2>
        <p class="landing-section-intro"><?= e($sections['benefits']['intro'] ?? '') ?></p>

        <?php if ($landing['benefits'] === []): ?>
            <div class="landing-empty">
                <i class="bi bi-stars" aria-hidden="true"></i>
                Sin beneficios publicados.
            </div>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($landing['benefits'] as $benefit): ?>
                    <div class="col-sm-6 col-lg-3">
                        <article class="landing-card">
                            <span class="landing-card-icon">
                                <i class="bi <?= e($benefit['icon']) ?>" aria-hidden="true"></i>
                            </span>
                            <h3 class="landing-card-title"><?= e($benefit['title']) ?></h3>
                            <p class="landing-card-text"><?= e($benefit['description']) ?></p>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- ── 5. Especificaciones técnicas ───────────────────────────────── -->
<section class="landing-section" id="especificaciones">
    <div class="container">
        <h2 class="landing-section-title"><?= e($sections['specs']['title'] ?? 'Especificaciones técnicas') ?></h2>
        <p class="landing-section-intro"><?= e($sections['specs']['intro'] ?? '') ?></p>

        <?php if ($landing['specs'] === []): ?>
            <div class="landing-empty">
                <i class="bi bi-cpu" aria-hidden="true"></i>
                Sin especificaciones publicadas.
            </div>
        <?php else: ?>
            <div class="landing-spec">
                <?php foreach ($landing['specs'] as $spec): ?>
                    <div class="landing-spec-item">
                        <span class="landing-spec-label"><?= e($spec['label']) ?></span>
                        <span class="landing-spec-value"><?= e($spec['value']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- ── 6. Experiencia visual ──────────────────────────────────────── -->
<section class="landing-section" id="experiencia">
    <div class="container">
        <h2 class="landing-section-title"><?= e($sections['gallery']['title'] ?? 'El sistema por dentro') ?></h2>
        <p class="landing-section-intro"><?= e($sections['gallery']['intro'] ?? '') ?></p>

        <?php if ($landing['gallery'] === []): ?>
            <div class="landing-empty">
                <i class="bi bi-images" aria-hidden="true"></i>
                Aún no hay capturas publicadas. Se añaden desde Configuración → Portada.
            </div>
        <?php else: ?>
            <div class="landing-gallery">
                <?php foreach ($landing['gallery'] as $shot): ?>
                    <figure class="landing-shot">
                        <img src="<?= e($shot['image']) ?>" alt="<?= e($shot['alt']) ?>" loading="lazy" decoding="async">
                        <?php if ($shot['caption'] !== ''): ?>
                            <figcaption><?= e($shot['caption']) ?></figcaption>
                        <?php endif; ?>
                    </figure>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
