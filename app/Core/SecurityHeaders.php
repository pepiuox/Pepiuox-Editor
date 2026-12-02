<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Cabeceras de seguridad de la aplicación.
 *
 * ── Qué problema resuelve ───────────────────────────────────────────
 * La aplicación no enviaba ninguna política de seguridad: ni `CSP`, ni
 * `X-Frame-Options`, ni `Referrer-Policy`, ni `HSTS`. Eso dejaba tres frentes
 * abiertos de golpe: cualquier sitio podía incrustar el panel en un `<frame>`
 * (clickjacking), el navegador contaba a terceros a qué URL interna se había
 * llegado, y no había nada que limitara de dónde puede cargarse un script.
 *
 * ── La decisión difícil: `'unsafe-inline'` ──────────────────────────
 * Las vistas del proyecto llevan cientos de `<script>` y `<style>` en línea y
 * atributos `onclick`, así que una política sin `'unsafe-inline'` dejaría la
 * aplicación en blanco. Se permite, y con ello se asume que la CSP **no frena un
 * XSS por sí sola**: el riesgo de inyección de `content_js` sigue abierto (R-04 en
 * `docs/ESPECIFICACIONES_TECNICAS.md`) y se cierra con permisos y saneado, no con
 * esta cabecera. Lo que sí se consigue hoy, y no es poco:
 *
 *   - `frame-ancestors 'self'` + `X-Frame-Options`: fin del clickjacking.
 *   - `object-src 'none'`, `base-uri 'self'`, `form-action 'self'`: nada de
 *     `<object>`, ni de reescribir la base del documento, ni de enviar
 *     formularios a otro dominio.
 *   - `default-src 'self'`: un `<img>`, `<script>` o `fetch` a un dominio no
 *     declarado no se carga.
 *   - Sin `'unsafe-eval'`: `eval` y el constructor `Function` quedan bloqueados.
 *
 * Los proveedores de medición (Configuración → Analítica) sí necesitan cargar sus
 * scripts; sus dominios están declarados aquí porque son fijos, no configurables.
 *
 * @package App\Core
 * @since   1.1.2
 */
final class SecurityHeaders
{
    /**
     * Dominios de los proveedores de medición que el dueño puede activar.
     *
     * Coinciden con los que emite `AnalyticsProvidersService`. Si se añade un
     * proveedor nuevo allí, hay que añadirlo aquí o su script no cargará.
     */
    public const PROVEEDORES = [
        'https://www.googletagmanager.com',
        'https://www.google-analytics.com',
        'https://www.clarity.ms',
        'https://mc.yandex.ru',
        'https://plausible.io',
    ];

    /**
     * Nonce de esta petición para los `<script>` en línea.
     *
     * Se genera una vez por petición (16 bytes aleatorios en base64) y se reutiliza
     * en la cabecera y en cada etiqueta. Es lo que permite quitar
     * `'unsafe-inline'` de `script-src`: solo ejecuta el código en línea que lleva
     * el valor correcto, que cambia en cada respuesta.
     *
     * @var string|null
     */
    private static ?string $nonce = null;

    /**
     * Devuelve el nonce de la petición actual, generándolo la primera vez.
     *
     * @return string
     */
    public static function nonce(): string
    {
        if (self::$nonce === null) {
            self::$nonce = base64_encode(random_bytes(16));
        }

        return self::$nonce;
    }

    /**
     * Política de contenido (CSP).
     *
     * Es pura a propósito: devuelve el texto y no envía nada, para poder probarla
     * sin cabeceras.
     *
     * @return string Valor de la cabecera `Content-Security-Policy`
     */
    public static function policy(): string
    {
        $proveedores = implode(' ', self::PROVEEDORES);

        return implode('; ', [
            "default-src 'self'",
            // Los `<script>` en línea llevan el nonce de la petición; los externos
            // son nuestros (`'self'`) o de los proveedores declarados. Sin
            // `'unsafe-inline'` y sin `'unsafe-eval'`.
            "script-src 'self' 'nonce-" . self::nonce() . "' " . $proveedores,
            // Los manejadores en línea (`onclick`, `onsubmit`…) no admiten nonce:
            // se permiten aquí y solo aquí, mientras no se migren a `addEventListener`.
            "script-src-attr 'unsafe-inline'",
            "style-src 'self' 'unsafe-inline'",
            // Imágenes de los bloques de ejemplo (marcadores), del editor y del
            // usuario: se admiten https y `blob:` (vista previa del builder).
            "img-src 'self' data: blob: https:",
            "font-src 'self' data:",
            "connect-src 'self' " . $proveedores,
            // Mapas y vídeos incrustados en el contenido publicado.
            "frame-src 'self' https:",
            "media-src 'self' https:",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            // Nadie incrusta el panel ni la web pública en un marco ajeno.
            "frame-ancestors 'self'",
        ]);
    }

    /**
     * Envía las cabeceras de seguridad de la respuesta.
     *
     * Idempotente: si ya se enviaron cabeceras no hace nada, así puede llamarse
     * desde varios puntos de entrada sin duplicar.
     *
     * @param  bool $https ¿La petición llega por HTTPS? Solo entonces se envía HSTS
     * @return void
     */
    public static function send(bool $https): void
    {
        if (headers_sent()) {
            return;
        }

        header('Content-Security-Policy: ' . self::policy());
        // Compatibilidad con navegadores antiguos que no entienden `frame-ancestors`.
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=(), usb=()');

        // HSTS solo por HTTPS: enviarlo por http no tiene efecto y confunde.
        if ($https) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }

    /**
     * ¿La petición actual llega por HTTPS?
     *
     * @return bool
     */
    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            return true;
        }

        // Detrás de un proxy TLS, el proxy marca la cabecera.
        return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }
}
