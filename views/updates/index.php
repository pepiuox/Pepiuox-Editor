<?php
/**
 * Actualizaciones de la plataforma (solo Super admin).
 *
 * @var array<string, mixed> $status Resultado de UpdateService::status()
 */
$pageTitle = 'Actualizaciones';
$s = $status ?? [];
$pending = is_array($s['pending_migrations'] ?? null) ? $s['pending_migrations'] : [];
$ok = !empty($s['ok']);
$codeOlder = !empty($s['code_older']);
$updateAvailable = !empty($s['update_available']);
$installed = $s['installed_version'] ?? null;
?>
<div class="card">
    <div class="card-header">
        <h3><i class="bi bi-arrow-repeat"></i> Actualizaciones de la plataforma</h3>
        <p class="form-text mb-0">Solo el rol <strong>Super admin</strong> puede ejecutar una actualización.</p>
    </div>
    <div class="card-body">

        <?php if (!$ok): ?>
            <div class="alert alert-danger" role="alert">
                <i class="bi bi-exclamation-triangle"></i>
                <?= e((string) ($s['error'] ?? 'No se pudo leer el estado de la plataforma.')) ?>
            </div>
        <?php else: ?>

            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="stat-card">
                        <div class="stat-icon"><i class="bi bi-box"></i></div>
                        <div class="stat-value"><?= e((string) ($s['current_version'] ?? '—')) ?></div>
                        <div class="stat-label">Versión del código desplegado</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card">
                        <div class="stat-icon"><i class="bi bi-database"></i></div>
                        <div class="stat-value"><?= e($installed !== null ? (string) $installed : 'Sin registrar') ?></div>
                        <div class="stat-label">Versión registrada en la base</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card">
                        <div class="stat-icon"><i class="bi bi-diagram-3"></i></div>
                        <div class="stat-value"><?= count($pending) ?></div>
                        <div class="stat-label">Migraciones pendientes (<?= (int) ($s['total_migrations'] ?? 0) ?> en el paquete)</div>
                    </div>
                </div>
            </div>

            <?php if ($codeOlder): ?>
                <div class="alert alert-warning" role="alert">
                    <i class="bi bi-exclamation-triangle"></i>
                    El código desplegado (<?= e((string) $s['current_version']) ?>) es anterior a la versión registrada
                    (<?= e((string) $installed) ?>). Despliega primero el paquete nuevo; no se aplican migraciones hacia atrás.
                </div>
            <?php elseif ($updateAvailable): ?>
                <div class="alert alert-info" role="alert">
                    <i class="bi bi-info-circle"></i>
                    Hay una actualización pendiente:
                    <?= e($installed !== null ? (string) $installed : 'instalación anterior') ?> →
                    <strong><?= e((string) $s['current_version']) ?></strong>.
                    Las migraciones se aplican en orden y solo se registran si terminan correctamente.
                </div>
            <?php else: ?>
                <div class="alert alert-success" role="alert">
                    <i class="bi bi-check-circle"></i>
                    La plataforma está al día en la versión <strong><?= e((string) $s['current_version']) ?></strong>.
                </div>
            <?php endif; ?>

            <?php if ($pending !== []): ?>
                <h4 class="h6 mb-2">Migraciones pendientes</h4>
                <ul class="list-group mb-4">
                    <?php foreach ($pending as $id): ?>
                        <li class="list-group-item d-flex align-items-center gap-2">
                            <i class="bi bi-file-earmark-code"></i>
                            <code><?= e((string) $id) ?></code>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if (!empty($s['needs_registration'])): ?>
                <div class="alert alert-warning" role="alert">
                    <i class="bi bi-info-circle"></i>
                    Esta base no tiene registro de versión (instalación anterior al actualizador). Para adoptarla como
                    línea base sin ejecutar SQL usa por consola:
                    <code>php bin/update.php --adopt --super-admin=TU_USUARIO --yes</code>.
                    También puedes continuar: las migraciones ya existentes se omiten por sus códigos idempotentes.
                </div>
            <?php endif; ?>

            <?php if ($updateAvailable && !$codeOlder): ?>
                <form method="post" action="<?= url('admin/updates/run') ?>" class="card" autocomplete="off">
                    <?= \App\Core\CSRF::field() ?>
                    <div class="card-body">
                        <?php if ($pending !== []): ?>
                            <h4 class="h6 mb-2"><i class="bi bi-key"></i> Permisos de esquema para las migraciones</h4>
                            <p class="form-text">
                                La aplicación usa un usuario MySQL con permisos mínimos. Para aplicar las migraciones indica
                                una cuenta con permiso de esquema (ALTER/CREATE/INDEX). Solo se usa en esta petición:
                                no se guarda en cookies, ni en la base, ni en el log. Si el entorno ya tiene
                                <code>DB_ROOT_USER</code> y <code>DB_ROOT_PASSWORD</code>, puedes dejar estos campos vacíos.
                            </p>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="db_admin_user">Usuario administrador de MySQL</label>
                                    <input type="text" class="form-control" id="db_admin_user" name="db_admin_user"
                                           value="" autocomplete="off" spellcheck="false">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="db_admin_pass">Contraseña de administración de MySQL</label>
                                    <input type="password" class="form-control" id="db_admin_pass" name="db_admin_pass"
                                           value="" autocomplete="new-password">
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-arrow-repeat"></i>
                                <?= $pending !== [] ? 'Aplicar migraciones y actualizar' : 'Registrar versión ' . e((string) $s['current_version']) ?>
                            </button>
                            <span class="form-text mb-0">No se borran datos ni se ejecutan migraciones descendentes.</span>
                        </div>
                    </div>
                </form>
            <?php endif; ?>

            <details class="mt-4">
                <summary class="text-muted">Detalles técnicos</summary>
                <div class="mt-2 small text-muted">
                    <div>Instalada el: <?= e((string) ($s['installed_at'] ?? '—')) ?></div>
                    <div>Última actualización: <?= e((string) ($s['updated_at'] ?? '—')) ?></div>
                    <div>Migraciones registradas: <?= count(is_array($s['applied_migrations'] ?? null) ? $s['applied_migrations'] : []) ?></div>
                </div>
            </details>
        <?php endif; ?>

    </div>
</div>
