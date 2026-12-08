<?php $pageTitle = 'Páginas'; ?>
<div class="card">
<div class="card-header">
<h3><i class="bi bi-file-earmark-richtext"></i> Páginas</h3>
<!-- `flex-wrap`: sin él, en una pantalla estrecha la fila de filtros y el
     botón «Nueva» se salían de la tarjeta y `.card { overflow: hidden }`
     los recortaba. La regla general vive en maker.css (§22.4); la clase
     se deja explícita porque es la cabecera que más botones acumula. -->
<div class="d-flex gap-2 flex-wrap">
<a class="btn btn-ghost btn-sm <?= !$status?'active':'' ?>" href="<?= url('admin/pages') ?>">Todas</a>
<a class="btn btn-ghost btn-sm <?= $status==='published'?'active':'' ?>" href="<?= url('admin/pages?status=published') ?>">Publicadas</a>
<a class="btn btn-ghost btn-sm <?= $status==='draft'?'active':'' ?>" href="<?= url('admin/pages?status=draft') ?>">Borradores</a>
<?php if (\App\Core\Auth::can('pages.create')): ?>
<a class="btn btn-primary btn-sm" href="<?= url('admin/pages/create') ?>"><i class="bi bi-plus"></i> Nueva</a>
<?php endif; ?>
</div>
</div>
<!-- `.table-responsive`: la tarjeta recorta con `overflow: hidden` y esta
     tabla tiene ocho columnas. Sin el contenedor desplazable, la última
     columna —las acciones— quedaba cortada e inalcanzable en móvil. -->
<div class="card-body p-0">
<div class="table-responsive">
<table class="table">
<thead><tr><th scope="col">ID</th><th scope="col">Título</th><th scope="col">Slug</th><th scope="col">Plantilla</th><th scope="col">Estado</th><th scope="col">Autor</th><th scope="col">Actualizada</th><th scope="col"><span class="visually-hidden">Acciones</span></th></tr></thead>
<tbody>
<?php foreach ($pages as $p): ?>
<tr>
<td><?= (int)$p['id'] ?></td>
<td>
<a href="<?= url("admin/pages/{$p['id']}/edit") ?>"><?= e($p['title']) ?></a>
<?php if (!empty($p['startpage'])): ?><span class="badge badge-published">HOME</span><?php endif; ?>
</td>
<td><code>/<?= e($p['slug']) ?></code></td>
<td><?= e($p['template_name'] ?? '—') ?></td>
<td><span class="badge badge-<?= $p['status'] ?>"><?= e($p['status']) ?></span></td>
<td><?= e($p['author_name'] ?? '—') ?></td>
<td><?= e($p['updated_at']) ?></td>
<td class="text-end">
<div class="d-inline-flex align-items-center gap-1 flex-nowrap">
<!-- Builder visual -->
<a class="btn btn-primary btn-sm" href="<?= url("admin/pages/{$p['id']}/builder") ?>" title="Builder visual">
<i class="bi bi-palette" aria-hidden="true"></i> Builder
</a>
<!-- Editor de metadatos -->
<a class="btn btn-ghost btn-sm" href="<?= url("admin/pages/{$p['id']}/edit") ?>" title="Editar metadatos" aria-label="Editar metadatos de <?= e($p['title']) ?>">
<i class="bi bi-code-slash" aria-hidden="true"></i>
</a>
<!-- Vista previa pública -->
<a class="btn btn-ghost btn-sm" href="<?= url($p['slug']) ?>" target="_blank" rel="noopener" title="Ver" aria-label="Ver la página <?= e($p['title']) ?>">
<i class="bi bi-eye" aria-hidden="true"></i>
</a>
<!-- Eliminar -->
<?php if (\App\Core\Auth::can('pages.delete')): ?>
<form method="post" action="<?= url("admin/pages/{$p['id']}/delete") ?>" class="d-inline" onsubmit="return confirm('¿Eliminar?')">
<?= \App\Core\CSRF::field() ?>
<button class="btn btn-ghost btn-sm text-danger" title="Eliminar" aria-label="Eliminar la página <?= e($p['title']) ?>"><i class="bi bi-trash" aria-hidden="true"></i></button>
</form>
<?php endif; ?>
</div>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>
</div>