<?php

/**
 * Asistente web de instalación de PePiuoX Editor.
 *
 * La lógica de instalación vive en App\Services\InstallerService y se comparte
 * con el instalador CLI `bin/install.php`. Este archivo solo añade las guardas
 * del modo web:
 *
 *  1. Token de un solo uso: `php install.php --make-token` o variable de
 *     entorno INSTALL_TOKEN.
 *  2. Solo loopback, salvo `php install.php --allow-remote` o
 *     INSTALL_ALLOW_REMOTE=1.
 *  3. Límite de intentos fallidos de token.
 *  4. Al terminar se escribe storage/.installed y responde 410 para siempre.
 *
 * Para instalar por consola: `php bin/install.php --help`.
 *
 * @package Installer
 */

declare(strict_types=1);

$root       = __DIR__;
$storageDir = $root . '/storage';
$lockFile   = $storageDir . '/.installed';
$tokenFile  = $storageDir . '/.install-token';
$attempts   = $storageDir . '/.install-attempts';

const INSTALL_TOKEN_TTL = 3600;
const INSTALL_MAX_TRIES = 20;

// ═══════════════════════════════════════════════════════════════════
// MODO CONSOLA: utilidades del asistente web
// ═══════════════════════════════════════════════════════════════════
if (PHP_SAPI === 'cli') {
    $args = $argv ?? [];

    if (in_array('--allow-remote', $args, true)) {
        if (is_file($lockFile)) {
            fwrite(STDERR, "Ya está instalado (storage/.installed existe).\n");
            exit(1);
        }
        if (!is_dir($storageDir) && !@mkdir($storageDir, 0775, true) && !is_dir($storageDir)) {
            fwrite(STDERR, "No se pudo crear storage/.\n");
            exit(1);
        }
        $flag = $storageDir . '/.install-allow-remote';
        if (@file_put_contents($flag, date('c') . PHP_EOL, LOCK_EX) === false) {
            fwrite(STDERR, "No se pudo escribir {$flag}. Revisa permisos de storage/.\n");
            exit(1);
        }
        @chmod($flag, 0600);
        echo "Instalación web remota permitida.\n";
        echo "Se revoca sola al terminar (o borrando storage/.install-allow-remote).\n";
        echo "Genera el token con: php install.php --make-token\n";
        exit(0);
    }

    if (in_array('--make-token', $args, true)) {
        if (is_file($lockFile)) {
            fwrite(STDERR, "Ya está instalado (storage/.installed existe). No se genera token.\n");
            exit(1);
        }
        if (!is_dir($storageDir) && !@mkdir($storageDir, 0775, true) && !is_dir($storageDir)) {
            fwrite(STDERR, "No se pudo crear storage/.\n");
            exit(1);
        }
        $token = bin2hex(random_bytes(24));
        if (@file_put_contents($tokenFile, $token . PHP_EOL, LOCK_EX) === false) {
            fwrite(STDERR, "No se pudo escribir el token. Revisa permisos de storage/.\n");
            exit(1);
        }
        @chmod($tokenFile, 0600);
        echo "Token creado. Válido 1 hora:\n\n  {$token}\n\n";
        echo "Abre http://<host>/install.php y pégalo.\n";
        echo "Al terminar se borra solo.\n";
        exit(0);
    }

    fwrite(STDERR, "Asistente web: php install.php --make-token | --allow-remote\n");
    fwrite(STDERR, "Instalación completa por consola: php bin/install.php --help\n");
    exit(2);
}

// ═══════════════════════════════════════════════════════════════════
// MODO WEB
// ═══════════════════════════════════════════════════════════════════
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, max-age=0');

require __DIR__ . '/app/Services/SqlScriptService.php';
require __DIR__ . '/app/Services/UpdateService.php';
require __DIR__ . '/app/Services/InstallerService.php';

use App\Services\InstallerService;

/** Escapa para HTML. */
function install_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Respuesta de error del asistente. */
function install_fail(int $code, string $message): void
{
    http_response_code($code);
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Instalador</title>'
        . '<body style="font-family:system-ui;padding:2rem;max-width:680px;margin:auto">'
        . '<h1 style="font-size:1.2rem">No disponible</h1><p>' . install_h($message) . '</p>'
        . '</body></html>';
    exit;
}

if (InstallerService::isInstalled($root)) {
    install_fail(410, 'La plataforma ya está instalada. Este asistente está desactivado.');
}

$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$isLocal = in_array($ip, ['127.0.0.1', '::1'], true);
$remoteFlag = is_file($storageDir . '/.install-allow-remote');
$remoteEnv = getenv('INSTALL_ALLOW_REMOTE') === '1';
if (!$isLocal && !$remoteFlag && !$remoteEnv) {
    install_fail(
        403,
        'La instalación web remota no está habilitada. Ejecuta una vez en el servidor '
        . '«php install.php --allow-remote», o usa la instalación por consola: php bin/install.php.'
    );
}

$intentos = is_file($attempts) ? (int) trim((string) @file_get_contents($attempts)) : 0;
if ($intentos >= INSTALL_MAX_TRIES) {
    install_fail(429, 'Demasiados intentos fallidos de token. Borra storage/.install-attempts para reiniciar el contador.');
}

$envToken = trim((string) getenv('INSTALL_TOKEN'));
$fileToken = is_file($tokenFile) ? trim((string) @file_get_contents($tokenFile)) : '';
if ($fileToken !== '' && time() - (int) @filemtime($tokenFile) > INSTALL_TOKEN_TTL) {
    @unlink($tokenFile);
    $fileToken = '';
}
$tokenGuardado = $fileToken !== '' ? $fileToken : $envToken;
if ($tokenGuardado === '') {
    install_fail(
        403,
        'No hay token de instalación. Genera uno con «php install.php --make-token» '
        . 'o define INSTALL_TOKEN en el entorno del servidor.'
    );
}

$tokenRecibido = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
if ($tokenRecibido === '' || !hash_equals($tokenGuardado, $tokenRecibido)) {
    @file_put_contents($attempts, (string) ($intentos + 1), LOCK_EX);
    http_response_code(403);
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Instalador</title>'
        . '<body style="font-family:system-ui;padding:2rem;max-width:680px;margin:auto">'
        . '<h1 style="font-size:1.2rem">Token de instalación</h1>'
        . '<p>Ejecuta en el servidor <code>php install.php --make-token</code> (o define INSTALL_TOKEN) y pega aquí el token.</p>'
        . '<form method="post"><input name="token" autocomplete="off" '
        . 'style="padding:.5rem;width:100%;font-family:monospace" placeholder="token">'
        . '<button style="margin-top:.75rem;padding:.5rem 1rem">Continuar</button></form>'
        . '<p style="color:#666;font-size:.85rem">Intentos: ' . ($intentos + 1) . ' de ' . INSTALL_MAX_TRIES . '</p>'
        . '</body></html>';
    exit;
}

$problemas = InstallerService::requirements($root);
$aplicado = null;
$error = null;
$defaultUrl = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://')
    . (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string) ($_POST['paso'] ?? '') === '2') {
    $pass = (string) ($_POST['admin_pass'] ?? '');
    $pass2 = (string) ($_POST['admin_pass_confirm'] ?? '');
    if ($pass !== $pass2) {
        $error = 'Las dos contraseñas del Super admin no coinciden.';
    } elseif ($problemas !== []) {
        $error = implode(' ', $problemas);
    } else {
        $result = InstallerService::install([
            'db_host' => (string) ($_POST['db_host'] ?? '127.0.0.1'),
            'db_port' => (string) ($_POST['db_port'] ?? '3306'),
            'db_name' => (string) ($_POST['db_name'] ?? ''),
            'db_user' => (string) ($_POST['db_user'] ?? ''),
            'db_pass' => (string) ($_POST['db_pass'] ?? ''),
            'site_url' => (string) ($_POST['site_url'] ?? $defaultUrl),
            'admin_user' => (string) ($_POST['admin_user'] ?? ''),
            'admin_email' => (string) ($_POST['admin_email'] ?? ''),
            'admin_pass' => $pass,
        ], $root);

        if (!empty($result['ok'])) {
            $aplicado = $result;
        } else {
            $error = implode(' ', $result['errors'] ?? ['No se pudo completar la instalación.']);
            if (!empty($result['detail'])) {
                error_log('[install web] ' . $result['detail']);
            }
        }
    }
}

$old = static function (string $key, string $default = '') use ($defaultUrl): string {
    $fallback = match ($key) {
        'db_host' => '127.0.0.1',
        'db_port' => '3306',
        'db_name' => 'web_editor_db',
        'site_url' => $defaultUrl,
        'admin_user' => 'admin',
        default => '',
    };
    return (string) ($_POST[$key] ?? ($default !== '' ? $default : $fallback));
};
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Instalación · PePiuoX Editor</title>
<style>
body{font-family:system-ui,-apple-system,'Segoe UI',sans-serif;background:#0d1117;color:#e6edf3;margin:0;padding:2rem 1rem;line-height:1.55}
main{max-width:680px;margin:0 auto}
h1{font-size:1.35rem;margin:0 0 .25rem}
p.lead{color:#8b949e;margin:0 0 1.5rem}
.card{background:#161b22;border:1px solid #30363d;border-radius:12px;padding:1.25rem;margin-bottom:1rem}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.75rem 1rem}
label{display:block;font-size:.85rem;margin:.75rem 0 .25rem;color:#c9d1d9}
input{width:100%;box-sizing:border-box;padding:.5rem .6rem;border-radius:8px;border:1px solid #30363d;background:#0d1117;color:#e6edf3}
button{margin-top:1.1rem;padding:.55rem 1.1rem;border-radius:8px;border:0;background:#00d4aa;color:#04120f;font-weight:600;cursor:pointer}
button[disabled]{opacity:.5;cursor:not-allowed}
ul{margin:.5rem 0 0;padding-left:1.1rem;font-size:.9rem}
li{margin:.2rem 0}
.ok{color:#00d4aa}.bad{color:#ff7b72}
code{background:#0d1117;padding:.1rem .35rem;border-radius:5px;font-size:.85em}
fieldset{border:1px solid #30363d;border-radius:10px;padding:.75rem 1rem 1rem;margin:1rem 0 0}
legend{font-size:.8rem;color:#8b949e;padding:0 .35rem}
</style>
</head>
<body>
<main>
<h1>Instalación de la plataforma</h1>
<p class="lead">Asistente web de un solo uso. Al terminar se desactiva solo.</p>

<?php if ($aplicado !== null): ?>
    <div class="card">
        <h2 class="ok" style="font-size:1rem;margin:0 0 .5rem">Instalación completada</h2>
        <p>Base de datos <code><?= install_h((string) ($_POST['db_name'] ?? '')) ?></code> lista con
           <?= (int) ($aplicado['tables'] ?? 0) ?> tablas. Versión registrada:
           <strong><?= install_h((string) ($aplicado['version'] ?? '')) ?></strong>.</p>
        <ul>
            <li>Credenciales guardadas en <code>01-TOOLS/mysql/.env</code> con permisos 0600.</li>
            <li>El token se ha borrado y el asistente responderá <code>410 Gone</code> a partir de ahora.</li>
            <li>Super admin creado: <?= !empty($aplicado['admin_created']) ? '<strong>sí</strong>' : 'no (ya existía uno en la base)' ?>.</li>
            <li>Entra en <code><?= install_h(rtrim((string) ($_POST['site_url'] ?? $defaultUrl), '/')) ?>/login</code>.</li>
            <li>Puedes borrar <code>install.php</code>: ya no hace falta.</li>
        </ul>
    </div>
<?php else: ?>

    <?php if ($error !== null): ?>
        <div class="card bad"><strong>No se pudo completar:</strong> <?= install_h($error) ?></div>
    <?php endif; ?>

    <div class="card">
        <strong>Requisitos</strong>
        <?php if ($problemas === []): ?>
            <p class="ok" style="margin:.4rem 0 0">Todo correcto: PHP <?= install_h(PHP_VERSION) ?> y extensiones presentes.</p>
        <?php else: ?>
            <ul class="bad"><?php foreach ($problemas as $p): ?><li><?= install_h($p) ?></li><?php endforeach; ?></ul>
        <?php endif; ?>
    </div>

    <form method="post" class="card" autocomplete="off">
        <input type="hidden" name="token" value="<?= install_h($tokenRecibido) ?>">
        <input type="hidden" name="paso" value="2">

        <fieldset>
            <legend>Base de datos</legend>
            <div class="grid">
                <div>
                    <label for="h">Servidor</label>
                    <input id="h" name="db_host" value="<?= install_h($old('db_host')) ?>">
                </div>
                <div>
                    <label for="p">Puerto</label>
                    <input id="p" name="db_port" value="<?= install_h($old('db_port')) ?>">
                </div>
                <div>
                    <label for="n">Base de datos (se crea si no existe)</label>
                    <input id="n" name="db_name" value="<?= install_h($old('db_name')) ?>">
                </div>
                <div>
                    <label for="u">Usuario</label>
                    <input id="u" name="db_user" value="<?= install_h($old('db_user')) ?>">
                </div>
                <div>
                    <label for="w">Contraseña</label>
                    <input id="w" name="db_pass" type="password" value="">
                </div>
            </div>
        </fieldset>

        <fieldset>
            <legend>Sitio y primer Super admin</legend>
            <label for="site_url">URL pública</label>
            <input id="site_url" name="site_url" type="url" value="<?= install_h($old('site_url')) ?>">
            <div class="grid">
                <div>
                    <label for="admin_user">Usuario del Super admin</label>
                    <input id="admin_user" name="admin_user" value="<?= install_h($old('admin_user')) ?>">
                </div>
                <div>
                    <label for="admin_email">Correo</label>
                    <input id="admin_email" name="admin_email" type="email" value="<?= install_h($old('admin_email')) ?>">
                </div>
                <div>
                    <label for="admin_pass">Contraseña (mínimo 12)</label>
                    <input id="admin_pass" name="admin_pass" type="password" value="" autocomplete="new-password">
                </div>
                <div>
                    <label for="admin_pass_confirm">Repetir contraseña</label>
                    <input id="admin_pass_confirm" name="admin_pass_confirm" type="password" value="" autocomplete="new-password">
                </div>
            </div>
        </fieldset>

        <button type="submit"<?= $problemas === [] ? '' : ' disabled' ?>>Instalar</button>
        <p style="color:#8b949e;font-size:.8rem;margin:.75rem 0 0">
            Si la base ya tiene tablas se respeta su contenido. El Super admin solo se crea si no existe ninguno.
        </p>
    </form>
<?php endif; ?>
</main>
</body>
</html>
