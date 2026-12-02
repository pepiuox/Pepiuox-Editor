<?php
namespace App\Core;

class CSRF
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function field(): string
    {
        $cfg = require __DIR__ . '/../../config/config.php';
        $name = $cfg['csrf']['token_name'];
        return '<input type="hidden" name="' . $name . '" value="' . self::token() . '">';
    }

    public static function verify(?string $token = null): bool
    {
        $cfg = require __DIR__ . '/../../config/config.php';
        $name = $cfg['csrf']['token_name'];
        // El token puede venir en el cuerpo (formularios) o en la cabecera
        // `X-CSRF-Token` (peticiones `fetch` que mandan JSON, que no tienen cuerpo
        // de formulario). Sin esto, un cliente JSON no tenía forma de demostrar
        // que la petición salía de la propia página.
        $token = $token ?? ($_POST[$name] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        if (!$token || empty($_SESSION['_csrf'])) return false;
        return hash_equals($_SESSION['_csrf'], $token);
    }

    public static function guard(): void
    {
        if (!self::verify()) {
            if ((new Request())->isAjax()) {
                Response::json(['success'=>false,'message'=>'Token CSRF inválido.'], 403);
            }
            Response::abort(403, 'Sesión inválida. Recarga la página.');
        }
    }
}