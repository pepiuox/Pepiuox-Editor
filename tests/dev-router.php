<?php

declare(strict_types=1);

/**
 * Router para el servidor de desarrollo de PHP (`php -S`).
 *
 *   php -S 127.0.0.1:8899 -t public tests/dev-router.php
 *
 * Reproduce lo que hace el `.htaccess` de Apache: si el archivo existe dentro de
 * `public/` se sirve tal cual, y cualquier otra ruta entra por `index.php`.
 *
 * Vive en `tests/` a propósito: es andamiaje de verificación y no debe quedar
 * dentro del document root ni desplegarse.
 *
 * @package Tests
 */

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$file = dirname(__DIR__) . '/public' . $path;

if ($path !== '/' && is_file($file)) {
    return false;
}

require dirname(__DIR__) . '/public/index.php';
