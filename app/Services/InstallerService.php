<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Núcleo compartido por el instalador web (`install.php`) y el de consola
 * (`bin/install.php`).
 *
 * Responsabilidades:
 *  - Comprobar requisitos del entorno.
 *  - Crear/abrir la base de datos y, si está vacía, importar el esquema base.
 *  - Escribir las credenciales en 01-TOOLS/mysql/.env con permisos 0600.
 *  - Crear el primer Super admin si la base todavía no tiene ninguno.
 *  - Registrar la versión instalada y las migraciones ya incluidas en el esquema.
 *  - Escribir storage/.installed para desactivar el asistente web.
 *
 * No depende de la sesión ni del contenedor de la aplicación: puede ejecutarse
 * antes de que exista una base de datos configurada.
 *
 * @package App\Services
 */
final class InstallerService
{
    public const LOCK_RELATIVE = 'storage/.installed';
    public const MIN_PHP = '8.2.0';
    public const REQUIRED_EXTENSIONS = ['pdo_mysql', 'mbstring', 'json', 'openssl', 'fileinfo', 'gd', 'curl', 'zip'];
    public const MIN_ADMIN_PASSWORD = 12;

    /**
     * @return array<int, string> Problemas encontrados; vacío si todo está bien.
     */
    public static function requirements(string $root): array
    {
        $problems = [];

        if (version_compare(PHP_VERSION, self::MIN_PHP, '<')) {
            $problems[] = 'PHP ' . PHP_VERSION . ': se necesita ' . self::MIN_PHP . ' o superior.';
        }
        foreach (self::REQUIRED_EXTENSIONS as $extension) {
            if (!extension_loaded($extension)) {
                $problems[] = 'Falta la extensión PHP ' . $extension . '.';
            }
        }
        foreach (['storage', 'uploads', '01-TOOLS/mysql'] as $relative) {
            $path = rtrim($root, '/\\') . '/' . $relative;
            if (is_dir($path) && !self::canWrite($path)) {
                $problems[] = $relative . '/ no tiene permiso de escritura.';
            }
        }
        if (self::sqlSource($root) === null) {
            $problems[] = 'No hay esquema SQL de instalación (db/install/initial_database.sql o db/db-full.sql). '
                . 'Usa un paquete completo o importa el esquema manualmente.';
        }

        return $problems;
    }

    /**
     * Comprueba escritura real creando y borrando un archivo temporal.
     *
     * `is_writable()` da falsos negativos en algunos Windows/ACL donde PHP sí
     * puede escribir; esta prueba mide el permiso que de verdad se usa.
     */
    private static function canWrite(string $dir): bool
    {
        $probe = rtrim($dir, '/\\') . '/.write-probe-' . bin2hex(random_bytes(4));
        $ok = @file_put_contents($probe, 'ok', LOCK_EX) !== false;
        @unlink($probe);
        return $ok;
    }

    public static function lockPath(string $root): string
    {
        return rtrim($root, '/\\') . '/' . self::LOCK_RELATIVE;
    }

    public static function isInstalled(string $root): bool
    {
        return is_file(self::lockPath($root));
    }

    /**
     * @return array<string, mixed>
     */
    public static function marker(string $root): array
    {
        $file = self::lockPath($root);
        if (!is_file($file)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    /**
     * Devuelve el volcado que se usará para una base vacía.
     */
    public static function sqlSource(string $root): ?string
    {
        $base = rtrim($root, '/\\');
        foreach (['db/install/initial_database.sql', 'db/db-full.sql'] as $relative) {
            $path = $base . '/' . $relative;
            if (is_file($path) && filesize($path) > 0) {
                return $path;
            }
        }
        return null;
    }

    /**
     * Instala la plataforma sobre una base nueva o ya existente.
     *
     * Si la base ya tiene tablas se respeta: no se borra ni se sobrescribe nada.
     * Solo se crea el Super admin cuando la tabla de usuarios no tiene ninguno.
     *
     * @param array<string, mixed> $input host, port, name, user, pass, site_url,
     *                                    admin_user, admin_email, admin_pass
     * @param callable|null        $log   function(string $message): void
     * @return array{ok: bool, errors: array<int, string>, message?: string, detail?: string,
     *               imported?: bool, tables?: int, admin_created?: bool, version?: string}
     */
    public static function install(array $input, string $root, ?callable $log = null): array
    {
        $log = $log ?? static function (string $message): void {};
        $errors = self::validate($input, $root);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $host = trim((string) $input['db_host']);
        $port = (int) $input['db_port'];
        $name = trim((string) $input['db_name']);
        $user = trim((string) $input['db_user']);
        $pass = (string) $input['db_pass'];
        $siteUrl = rtrim(trim((string) $input['site_url']), '/');
        $schema = self::sqlSource($root);

        if ($schema === null) {
            return ['ok' => false, 'errors' => ['No hay esquema SQL de instalación disponible.']];
        }

        $pdo = null;
        try {
            $log('Conectando a MySQL ' . $host . ':' . $port . '…');
            $server = new PDO(
                sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $port),
                $user,
                $pass,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );

            $server->exec('CREATE DATABASE IF NOT EXISTS `' . $name . '` CHARACTER SET utf8mb4');
            $server->exec('USE `' . $name . '`');
            $pdo = $server;

            $tables = (int) $pdo->query(
                'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()'
            )->fetchColumn();

            $imported = false;
            if ($tables === 0) {
                $log('Base vacía: importando esquema base…');
                SqlScriptService::runFile($pdo, $schema, [], null, true);
                $imported = true;
            } else {
                $check = $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
                $checkSettings = $pdo->query("SHOW TABLES LIKE 'settings'")->fetchColumn();
                if ($check === false || $checkSettings === false) {
                    throw new RuntimeException(
                        'La base de datos ya contiene tablas que no pertenecen a PePiuoX Editor. '
                        . 'Usa una base vacía o una instancia existente de la plataforma.'
                    );
                }
                $log('La base ya tiene ' . $tables . ' tablas: se conserva su contenido.');
            }

            $tablesAfter = (int) $pdo->query(
                'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()'
            )->fetchColumn();

            $adminCreated = false;
            $superAdmins = (int) $pdo->query(
                "SELECT COUNT(*) FROM users WHERE role = 'Super admin' AND is_active = 1"
            )->fetchColumn();
            if ($superAdmins === 0) {
                $log('Creando el primer Super admin…');
                $stmt = $pdo->prepare(
                    "INSERT INTO users (username, email, password_hash, full_name, role, is_active, locale, theme, timezone)
                     VALUES (?, ?, ?, ?, 'Super admin', 1, 'es', 'dark', 'Europe/Madrid')"
                );
                $stmt->execute([
                    trim((string) $input['admin_user']),
                    trim((string) $input['admin_email']),
                    password_hash((string) $input['admin_pass'], PASSWORD_DEFAULT, ['cost' => 12]),
                    trim((string) $input['admin_user']),
                ]);
                $adminCreated = true;
            } else {
                $log('La base ya tiene Super admin: no se crea ni modifica ninguna cuenta.');
            }

            $log('Guardando credenciales en 01-TOOLS/mysql/.env…');
            self::writeEnv($root, [
                'DB_DRIVER' => 'mysql',
                'DB_HOST' => $host,
                'DB_PORT' => (string) $port,
                'DB_NAME' => $name,
                'DB_USER' => $user,
                'DB_PASSWORD' => $pass,
                'DB_CHARSET' => 'utf8mb4',
                'APP_URL' => $siteUrl,
                'APP_DEBUG' => 'false',
                'SESSION_SECURE' => str_starts_with(strtolower($siteUrl), 'https://') ? 'true' : 'false',
            ]);

            $version = UpdateService::currentVersion($root);
            UpdateService::recordInstall($pdo, $root, $version);

            $storage = rtrim($root, '/\\') . '/storage';
            if (!is_dir($storage) && !@mkdir($storage, 0775, true) && !is_dir($storage)) {
                throw new RuntimeException('No se pudo crear storage/.');
            }
            $marker = json_encode(
                ['installed_at' => date('c'), 'version' => $version],
                JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
            );
            if (@file_put_contents(self::lockPath($root), $marker . PHP_EOL, LOCK_EX) === false) {
                throw new RuntimeException('No se pudo escribir storage/.installed.');
            }
            @chmod(self::lockPath($root), 0600);

            foreach (['.install-token', '.install-attempts', '.install-allow-remote'] as $legacy) {
                @unlink($storage . '/' . $legacy);
            }

            $log('Instalación completada.');
            return [
                'ok' => true,
                'errors' => [],
                'message' => 'Instalación completada.',
                'imported' => $imported,
                'tables' => $tablesAfter,
                'admin_created' => $adminCreated,
                'version' => $version,
            ];
        } catch (Throwable $e) {
            error_log('[Installer] ' . $e->getMessage());
            return [
                'ok' => false,
                'errors' => [
                    'No se pudo completar la instalación. Revisa los datos de conexión y los permisos del usuario MySQL.',
                ],
                'detail' => $e->getMessage(),
            ];
        }
    }

    /**
     * @return array<int, string>
     */
    private static function validate(array $input, string $root): array
    {
        $errors = [];
        $host = trim((string) ($input['db_host'] ?? ''));
        $port = (int) ($input['db_port'] ?? 0);
        $name = trim((string) ($input['db_name'] ?? ''));
        $user = trim((string) ($input['db_user'] ?? ''));
        $siteUrl = trim((string) ($input['site_url'] ?? ''));
        $adminUser = trim((string) ($input['admin_user'] ?? ''));
        $adminEmail = trim((string) ($input['admin_email'] ?? ''));
        $adminPass = (string) ($input['admin_pass'] ?? '');

        if ($host === '' || preg_match('/[\r\n]/', $host) || !preg_match('/^[A-Za-z0-9._:\-\[\]]+$/', $host)) {
            $errors[] = 'El servidor MySQL no es válido.';
        }
        if ($port < 1 || $port > 65535) {
            $errors[] = 'El puerto MySQL debe estar entre 1 y 65535.';
        }
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) {
            $errors[] = 'El nombre de la base solo admite letras, números y guion bajo (máximo 64).';
        }
        if ($user === '' || preg_match('/[\r\n]/', $user)) {
            $errors[] = 'El usuario MySQL es obligatorio.';
        }
        if (!filter_var($siteUrl, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $siteUrl)) {
            $errors[] = 'La URL pública debe empezar por http:// o https:// y ser una URL válida.';
        }
        if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $adminUser)) {
            $errors[] = 'El usuario del Super admin debe tener entre 3 y 50 caracteres (letras, números, punto, guion o guion bajo).';
        }
        if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL) || mb_strlen($adminEmail) > 100) {
            $errors[] = 'El correo del Super admin no es válido.';
        }
        if (mb_strlen($adminPass) < self::MIN_ADMIN_PASSWORD) {
            $errors[] = 'La contraseña del Super admin debe tener al menos ' . self::MIN_ADMIN_PASSWORD . ' caracteres.';
        }
        if ($errors === [] && self::sqlSource($root) === null) {
            $errors[] = 'No hay esquema SQL de instalación disponible.';
        }

        return $errors;
    }

    /**
     * Escribe o actualiza el .env de producción conservando las claves que ya
     * existían (APP_KEY, CRON_TOKEN, credenciales de root, etc.).
     *
     * @param array<string, string> $values
     */
    private static function writeEnv(string $root, array $values): void
    {
        $base = rtrim($root, '/\\');
        $target = $base . '/01-TOOLS/mysql/.env';
        $example = $base . '/01-TOOLS/mysql/.env.example';
        $dir = dirname($target);

        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('No se pudo crear 01-TOOLS/mysql/.');
        }

        $seed = is_file($target)
            ? (string) file_get_contents($target)
            : (is_file($example) ? (string) file_get_contents($example) : '');

        $clean = static fn (string $value): string => preg_replace('/[\r\n]+/', '', $value) ?? '';
        $existing = [];
        foreach (preg_split('/\R/', $seed) ?: [] as $line) {
            if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*)$/', $line, $m)) {
                $existing[$m[1]] = $m[2];
            }
        }

        foreach (['APP_KEY' => 32, 'CRON_TOKEN' => 24] as $key => $bytes) {
            if (!isset($existing[$key]) || trim($existing[$key], " \t\"'") === '') {
                $values[$key] = bin2hex(random_bytes($bytes));
            }
        }

        $pending = $values;
        $lines = [];
        foreach (preg_split('/\R/', $seed) ?: [] as $line) {
            if (preg_match('/^\s*([A-Z0-9_]+)\s*=/', $line, $m) && array_key_exists($m[1], $pending)) {
                $lines[] = $m[1] . '=' . $clean($pending[$m[1]]);
                unset($pending[$m[1]]);
                continue;
            }
            $lines[] = $line;
        }
        foreach ($pending as $key => $value) {
            $lines[] = $key . '=' . $clean($value);
        }

        $content = rtrim(implode(PHP_EOL, $lines), PHP_EOL) . PHP_EOL;
        if (@file_put_contents($target, $content, LOCK_EX) === false) {
            throw new RuntimeException('No se pudo escribir 01-TOOLS/mysql/.env.');
        }
        @chmod($target, 0600);
    }
}
