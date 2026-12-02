<?php
// No necesitas requerir config aquí, las constantes ya están cargadas globalmente
$current = \App\Core\Auth::user() ?? [];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<!-- Token CSRF en una etiqueta meta: las peticiones `fetch` que mandan JSON no
     tienen cuerpo de formulario, así que lo leen de aquí y lo envían en la
     cabecera `X-CSRF-Token`. `app.js` y la barra superior lo usan. -->
<meta name="csrf-token" content="<?= e(\App\Core\CSRF::token()) ?>">
<title>Admin · PePiuoX Editor</title>
<!-- Fuentes, Bootstrap y sus iconos se sirven desde el propio proyecto: el panel
     no depende de ningún CDN. Versiones y procedencia en
     public/assets/vendor/README.md. -->
<link rel="stylesheet" href="<?= e(asset_versioned('vendor/fonts/inter.css')) ?>">
<link rel="stylesheet" href="<?= e(asset_versioned('vendor/fonts/jetbrains-mono.css')) ?>">
<link href="<?= e(asset_versioned('vendor/bootstrap/bootstrap.min.css')) ?>" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset_versioned('vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
<link rel="stylesheet" href="<?= asset('css/maker.css') ?>">
</head>
<body>
<div class="wrapper">
  <?php include VIEWS_PATH . '/partials/sidebar.php'; ?>
  
  <div class="main">
    <?php include VIEWS_PATH . '/partials/topbar.php'; ?>
    
    <main class="main-content">
      <?php include VIEWS_PATH . '/partials/flash.php'; ?>
      <?= $content ?? '' ?>
    </main>
  </div>
</div>
<script src="<?= e(asset_versioned('vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>