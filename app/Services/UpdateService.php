<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Actualizador de la plataforma basado en versiones y migraciones.
 *
 * El código nuevo se despliega primero (paquete de release). Después, este
 * servicio:
 *   1. Compara `config/config.php → app_version` con la versión registrada.
 *   2. Detecta las migraciones `.up.sql` de db/migrations que aún no se han
 *      aplicado (registro en settings, grupo `system`).
 *   3. Aplica las pendientes en orden con una conexión con permisos de esquema.
 *   4. Registra migraciones aplicadas y la nueva versión.
 *
 * No descarga código de internet ni borra datos. Las migraciones se ejecutan
 * con los códigos idempotentes de `db/migrations/apply.php` (columna/índice
 * duplicado, DROP de algo inexistente, FK repetida).
 *
 * @package App\Services
 */
final class UpdateService
{
    private const GROUP = 'system';
    private const SKIP_CODES = [1060, 1061, 1022, 1091, 1826];

    public static function currentVersion(string $root): string
    {
        $file = rtrim($root, '/\\') . '/config/config.php';
        if (!is_file($file)) {
            return '0.0.0';
        }
        $cfg = require $file;
        return is_array($cfg) ? (string) ($cfg['app_version'] ?? '0.0.0') : '0.0.0';
    }

    /**
     * Migraciones disponibles en el código, ordenadas por nombre.
     *
     * @return array<string, string> id => ruta absoluta
     */
    public static function migrationFiles(string $root): array
    {
        $dir = rtrim($root, '/\\') . '/db/migrations';
        $out = [];
        foreach (glob($dir . '/*.up.sql') ?: [] as $path) {
            $id = basename($path, '.up.sql');
            $out[$id] = $path;
        }
        ksort($out, SORT_STRING);
        return $out;
    }

    /**
     * @param PDO $pdo Conexión de la aplicación
     * @return array{installed_version: ?string, applied_migrations: array<int, string>,
     *               installed_at: ?string, updated_at: ?string}
     */
    public static function installedInfo(PDO $pdo): array
    {
        $out = [
            'installed_version' => null,
            'applied_migrations' => [],
            'installed_at' => null,
            'updated_at' => null,
        ];
        try {
            $stmt = $pdo->prepare(
                "SELECT `key`, `value` FROM settings WHERE `group` = ? AND `key` IN ('installed_version','applied_migrations','installed_at','updated_at')"
            );
            $stmt->execute([self::GROUP]);
            $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (Throwable $e) {
            return $out;
        }

        if (isset($rows['installed_version']) && trim((string) $rows['installed_version']) !== '') {
            $out['installed_version'] = trim((string) $rows['installed_version']);
        }
        if (isset($rows['applied_migrations'])) {
            $decoded = json_decode((string) $rows['applied_migrations'], true);
            if (is_array($decoded)) {
                $out['applied_migrations'] = array_values(array_filter($decoded, 'is_string'));
            }
        }
        if (isset($rows['installed_at']) && $rows['installed_at'] !== '') {
            $out['installed_at'] = (string) $rows['installed_at'];
        }
        if (isset($rows['updated_at']) && $rows['updated_at'] !== '') {
            $out['updated_at'] = (string) $rows['updated_at'];
        }
        return $out;
    }

    /**
     * Estado de versiones y migraciones. No escribe nada.
     *
     * @return array<string, mixed>
     */
    public static function status(?PDO $pdo = null, ?string $root = null): array
    {
        $root = $root ?? dirname(__DIR__, 2);
        $current = self::currentVersion($root);
        $files = self::migrationFiles($root);

        try {
            $pdo = $pdo ?? Database::connection();
            $info = self::installedInfo($pdo);
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'error' => 'No se pudo leer el estado de la base de datos: ' . $e->getMessage(),
                'current_version' => $current,
                'installed_version' => null,
                'pending_migrations' => array_keys($files),
                'applied_migrations' => [],
                'update_available' => false,
                'needs_registration' => false,
                'code_older' => false,
            ];
        }

        $applied = $info['applied_migrations'];
        $pending = [];
        foreach ($files as $id => $path) {
            if (!in_array($id, $applied, true)) {
                $pending[$id] = $path;
            }
        }
        $installed = $info['installed_version'];
        $codeOlder = $installed !== null && version_compare($current, $installed, '<');
        $outdated = $installed !== null && version_compare($current, $installed, '>');
        $needsRegistration = $installed === null;

        return [
            'ok' => true,
            'error' => null,
            'current_version' => $current,
            'installed_version' => $installed,
            'installed_at' => $info['installed_at'],
            'updated_at' => $info['updated_at'],
            'pending_migrations' => array_keys($pending),
            'applied_migrations' => $applied,
            'total_migrations' => count($files),
            'update_available' => !$codeOlder && ($outdated || $needsRegistration || $pending !== []),
            'needs_registration' => $needsRegistration,
            'code_older' => $codeOlder,
        ];
    }

    /**
     * Registra una instalación recién hecha: el esquema base ya incluye todas
     * las migraciones empaquetadas, así que se marcan como aplicadas sin ejecutarlas.
     */
    public static function recordInstall(PDO $pdo, string $root, string $version): void
    {
        $ids = array_keys(self::migrationFiles($root));
        self::persist($pdo, $version, $ids, date('c'), date('c'));
    }

    /**
     * Aplica las migraciones pendientes y registra la versión del código.
     *
     * @param array{root?: string, admin_user?: string, admin_pass?: string,
     *              adopt?: bool, log?: callable} $options
     * @return array{ok: bool, message: string, from: ?string, to: string,
     *               applied_migrations?: array<int, string>, messages?: array<int, string>}
     */
    public static function update(array $options = []): array
    {
        $root = $options['root'] ?? dirname(__DIR__, 2);
        $log = $options['log'] ?? static function (string $m): void {};
        $adopt = (bool) ($options['adopt'] ?? false);

        $lockFile = rtrim($root, '/\\') . '/storage/.update.lock';
        $storage = dirname($lockFile);
        if (!is_dir($storage) && !@mkdir($storage, 0775, true) && !is_dir($storage)) {
            return ['ok' => false, 'message' => 'No se pudo acceder a storage/.', 'from' => null, 'to' => self::currentVersion($root)];
        }
        $lock = @fopen($lockFile, 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            return ['ok' => false, 'message' => 'Ya hay una actualización en curso.', 'from' => null, 'to' => self::currentVersion($root)];
        }

        try {
            $appPdo = $options['pdo'] ?? Database::connection();
            if (!$appPdo instanceof PDO) {
                return ['ok' => false, 'message' => 'La conexión de la aplicación no es válida.', 'from' => null, 'to' => self::currentVersion($root)];
            }
            $status = self::status($appPdo, $root);
            if (empty($status['ok'])) {
                return ['ok' => false, 'message' => (string) ($status['error'] ?? 'No se pudo leer el estado.'), 'from' => null, 'to' => $status['current_version']];
            }

            $from = $status['installed_version'];
            $current = (string) $status['current_version'];
            $files = self::migrationFiles($root);
            $applied = $status['applied_migrations'];
            $pending = [];
            foreach ($files as $id => $path) {
                if (!in_array($id, $applied, true)) {
                    $pending[$id] = $path;
                }
            }

            if (!empty($status['code_older'])) {
                return [
                    'ok' => false,
                    'message' => 'El código desplegado (' . $current . ') es anterior a la versión registrada ('
                        . (string) $from . '). No se aplica una actualización hacia atrás.',
                    'from' => $from,
                    'to' => $current,
                ];
            }

            if ($adopt) {
                self::persist($appPdo, $current, array_keys($files), date('c'), date('c'));
                return [
                    'ok' => true,
                    'message' => 'Versión ' . $current . ' registrada como línea base; no se ejecutó SQL.',
                    'from' => $from,
                    'to' => $current,
                    'applied_migrations' => [],
                    'messages' => ['Línea base adoptada con ' . count($files) . ' migraciones.'],
                ];
            }

            $messages = [];
            $appliedNow = [];
            if ($pending !== []) {
                $adminUser = trim((string) ($options['admin_user'] ?? ''));
                $adminPass = (string) ($options['admin_pass'] ?? '');
                if ($adminUser === '') {
                    $adminUser = (string) (getenv('DB_ROOT_USER') ?: getenv('DB_ADMIN_USER') ?: '');
                }
                if ($adminPass === '') {
                    $adminPass = (string) (getenv('DB_ROOT_PASSWORD') ?: getenv('DB_ADMIN_PASSWORD') ?: '');
                }
                if ($adminUser === '' || $adminPass === '') {
                    return [
                        'ok' => false,
                        'message' => 'Hay ' . count($pending) . ' migración(es) pendiente(s) y no hay credenciales con permiso de esquema. '
                            . 'Define DB_ROOT_USER/DB_ROOT_PASSWORD en el entorno o escríbelas en el formulario de actualización.',
                        'from' => $from,
                        'to' => $current,
                    ];
                }

                $cfgDb = require rtrim($root, '/\\') . '/config/database.php';
                $adminPdo = new PDO(
                    sprintf(
                        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                        (string) $cfgDb['host'],
                        (int) $cfgDb['port'],
                        (string) $cfgDb['dbname'],
                        (string) $cfgDb['charset']
                    ),
                    $adminUser,
                    $adminPass,
                    [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES => false,
                    ]
                );

                foreach ($pending as $id => $path) {
                    $log('Aplicando ' . $id . '…');
                    try {
                        $r = SqlScriptService::runFile($adminPdo, $path, self::SKIP_CODES);
                    } catch (Throwable $e) {
                        return [
                            'ok' => false,
                            'message' => 'Falló la migración ' . $id . ': ' . $e->getMessage()
                                . '. Las migraciones anteriores a esta sí quedaron registradas.',
                            'from' => $from,
                            'to' => $current,
                            'applied_migrations' => $appliedNow,
                            'messages' => $messages,
                        ];
                    }
                    $applied[] = $id;
                    $appliedNow[] = $id;
                    $messages[] = $id . ': ' . $r['applied'] . ' aplicada(s), ' . $r['skipped'] . ' omitida(s) por ya existir.';
                    self::persist($appPdo, $from, $applied, $status['installed_at'] ?? date('c'), date('c'));
                }
            }

            self::persist(
                $appPdo,
                $current,
                $applied,
                $status['installed_at'] ?? date('c'),
                date('c')
            );

            $already = $from === $current && $appliedNow === [];
            return [
                'ok' => true,
                'message' => $already
                    ? 'La plataforma ya está en la versión ' . $current . '; no hay migraciones pendientes.'
                    : 'Plataforma actualizada de ' . ($from ?? 'instalación anterior') . ' a ' . $current . '.',
                'from' => $from,
                'to' => $current,
                'applied_migrations' => $appliedNow,
                'messages' => $messages,
            ];
        } catch (Throwable $e) {
            error_log('[Update] ' . $e->getMessage());
            return ['ok' => false, 'message' => 'No se pudo actualizar: ' . $e->getMessage(), 'from' => null, 'to' => self::currentVersion($root)];
        } finally {
            if (is_resource($lock)) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
            @unlink($lockFile);
        }
    }

    /**
     * @param array<int, string> $applied
     */
    private static function persist(PDO $pdo, ?string $version, array $applied, string $installedAt, string $updatedAt): void
    {
        $values = [
            'installed_version' => (string) ($version ?? ''),
            'applied_migrations' => json_encode(array_values(array_unique($applied)), JSON_UNESCAPED_SLASHES),
            'installed_at' => $installedAt,
            'updated_at' => $updatedAt,
        ];
        $stmt = $pdo->prepare(
            "INSERT INTO settings (`group`, `key`, `value`, `type`, updated_at)
             VALUES (?, ?, ?, 'string', NOW())
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), `type` = VALUES(`type`), `updated_at` = NOW()"
        );
        foreach ($values as $key => $value) {
            $stmt->execute([self::GROUP, $key, $value]);
        }
    }
}
