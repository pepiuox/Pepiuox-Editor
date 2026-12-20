<?php

declare(strict_types=1);

/**
 * Prueba de integración del instalador y del actualizador.
 *
 * Crea una base TEMPORAL cuyo nombre empieza por `test_` (el usuario de la
 * aplicación tiene permisos sobre `test_%`), instala el esquema real, simula
 * una versión nueva con una migración y comprueba el registro. Al terminar
 * elimina la base temporal y el sandbox de archivos.
 *
 * Uso: php tests/instalacion/instalador-updater-test.php
 *
 * @package Tests
 */

$root = dirname(__DIR__, 2);
require $root . '/config/env.php';
load_env_file($root . '/01-TOOLS/mysql/.env');
require $root . '/app/Services/SqlScriptService.php';
require $root . '/app/Services/UpdateService.php';
require $root . '/app/Services/InstallerService.php';

use App\Services\InstallerService;
use App\Services\SqlScriptService;
use App\Services\UpdateService;

$passed = 0;
$failed = 0;
$check = static function (string $name, bool $ok, string $detail = '') use (&$passed, &$failed): void {
    $ok ? $passed++ : $failed++;
    echo ($ok ? '  OK    ' : '  FALLO ') . $name . ($ok || $detail === '' ? '' : ' -> ' . $detail) . "\n";
};

// ── 1. Separador SQL (sin base de datos) ─────────────────────────────
echo "== 1. Separador SQL ==\n";
$check('dos sentencias simples', count(SqlScriptService::split('SELECT 1; SELECT 2;')) === 2);
$check('punto y coma dentro de cadena no parte', count(SqlScriptService::split("INSERT INTO t VALUES ('a;b'); SELECT 2;")) === 2);
$check('comentarios de línea y bloque no cuentan', count(SqlScriptService::split("/* c; */ SELECT 1; -- x;\nSELECT 2;")) === 2);
$check('DELIMITER ;; conserva el cuerpo del trigger', count(SqlScriptService::split("DELIMITER ;;\nCREATE TRIGGER t AFTER INSERT ON x FOR EACH ROW BEGIN\n SET @a=1; SET @b=2;\nEND ;;\nDELIMITER ;\nSELECT 3;")) === 2);
$check('comentario ejecutable /*! … */ se conserva como SQL', count(SqlScriptService::split('/*!50001 CREATE VIEW v AS SELECT 1 */; SELECT 2;')) === 2);
$schemaPath = $root . '/db/install/initial_database.sql';
$statements = SqlScriptService::split((string) file_get_contents($schemaPath));
$delimiterLeft = 0;
$triggers = 0;
foreach ($statements as $s) {
    if (preg_match('/^DELIMITER\b/i', $s)) {
        $delimiterLeft++;
    }
    if (preg_match('/^CREATE TRIGGER/i', $s)) {
        $triggers++;
    }
}
$check('esquema base: más de 800 sentencias, sin DELIMITER sueltos', count($statements) > 800 && $delimiterLeft === 0, count($statements) . ' sentencias, ' . $delimiterLeft . ' DELIMITER');
$check('esquema base: los cuatro triggers se conservan', $triggers === 4, (string) $triggers);

// ── 2. Instalación aislada en base test_* ─────────────────────────────
echo "\n== 2. Instalación real en base temporal ==\n";
$host = (string) env('DB_HOST', '127.0.0.1');
$port = (int) env('DB_PORT', '3306');
$dbUser = (string) env('DB_USER', '');
$dbPass = (string) env('DB_PASSWORD', '');
$dbDriver = (string) env('DB_DRIVER', 'mysql');
if ($dbUser === '' || $dbPass === '') {
    fwrite(STDERR, "Faltan credenciales DB_* para la prueba.\n");
    exit(1);
}
$suffix = bin2hex(random_bytes(4));
$dbName = 'test_pepiuox_inst_' . $suffix;
$sandbox = __DIR__ . '/_tmp_' . $suffix;
$pdo = null;
$cleanup = static function () use (&$pdo, $dbName, $sandbox, $root): void {
    if ($pdo instanceof PDO) {
        try {
            $pdo->exec('DROP DATABASE IF EXISTS `' . $dbName . '`');
        } catch (Throwable $e) {
            // Se informa al final si no se pudo limpiar.
        }
    }
    if (is_dir($sandbox)) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sandbox, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($sandbox);
    }
};

try {
    foreach (['config', 'db/install', 'db/migrations', 'storage', 'uploads', '01-TOOLS/mysql'] as $dir) {
        mkdir($sandbox . '/' . $dir, 0775, true);
    }
    copy($root . '/db/install/initial_database.sql', $sandbox . '/db/install/initial_database.sql');
    copy($root . '/01-TOOLS/mysql/.env.example', $sandbox . '/01-TOOLS/mysql/.env.example');
    foreach (glob($root . '/db/migrations/*.up.sql') ?: [] as $migrationFile) {
        copy($migrationFile, $sandbox . '/db/migrations/' . basename($migrationFile));
    }
    file_put_contents($sandbox . '/config/config.php', "<?php return ['app_version' => '1.1.1'];\n");

    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $port),
        $dbUser,
        $dbPass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $pdo->exec('DROP DATABASE IF EXISTS `' . $dbName . '`');
    $pdo->exec('CREATE DATABASE `' . $dbName . '` CHARACTER SET utf8mb4');
    $pdo->exec('USE `' . $dbName . '`');

    $problems = InstallerService::requirements($sandbox);
    $check('requisitos del sandbox completos', $problems === [], implode(' | ', $problems));

    $adminPass = 'ClaveSegura12345!';
    $result = InstallerService::install([
        'db_host' => $host,
        'db_port' => (string) $port,
        'db_name' => $dbName,
        'db_user' => $dbUser,
        'db_pass' => $dbPass,
        'site_url' => 'https://test.local',
        'admin_user' => 'super_test',
        'admin_email' => 'super_test@example.test',
        'admin_pass' => $adminPass,
    ], $sandbox);
    $check('instalación completada', !empty($result['ok']), implode(' ', $result['errors'] ?? []) . ' ' . ($result['detail'] ?? ''));
    $check('el esquema se importó', !empty($result['imported']) && (int) ($result['tables'] ?? 0) >= 50, (string) ($result['tables'] ?? 0) . ' tablas');
    $check('se creó el Super admin', !empty($result['admin_created']));

    $adminRow = $pdo->query("SELECT username, email, role, is_active, password_hash FROM users WHERE username = 'super_test'")->fetch();
    $check('Super admin con rol y contraseña correctos', $adminRow && $adminRow['role'] === 'Super admin' && (int) $adminRow['is_active'] === 1 && password_verify($adminPass, (string) $adminRow['password_hash']));

    $meta = UpdateService::installedInfo($pdo);
    $check('versión instalada registrada como 1.1.1', $meta['installed_version'] === '1.1.1', (string) $meta['installed_version']);
    $check('las 7 migraciones empaquetadas quedan marcadas como aplicadas', count($meta['applied_migrations']) === 7, (string) count($meta['applied_migrations']));
    $check('existen triggers y vistas creados por el esquema', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = DATABASE()")->fetchColumn() === 4 && (int) $pdo->query("SELECT COUNT(*) FROM information_schema.views WHERE table_schema = DATABASE()")->fetchColumn() >= 2);

    $envText = (string) file_get_contents($sandbox . '/01-TOOLS/mysql/.env');
    $check('.env con la base temporal, APP_URL y APP_KEY generada', str_contains($envText, 'DB_NAME=' . $dbName) && str_contains($envText, 'APP_URL=https://test.local') && (bool) preg_match('/^APP_KEY=[0-9a-f]{64}\r?$/m', $envText));

    $status = UpdateService::status($pdo, $sandbox);
    $check('estado al día tras instalar', !empty($status['ok']) && empty($status['update_available']) && $status['pending_migrations'] === [], json_encode($status));

    // ── 3. Simular versión nueva con migración ────────────────────────
    echo "\n== 3. Actualización a una versión nueva ==\n";
    file_put_contents($sandbox . '/config/config.php', "<?php return ['app_version' => '1.1.2'];\n");
    file_put_contents(
        $sandbox . '/db/migrations/2099_12_31_prueba_actualizador.up.sql',
        "CREATE TABLE IF NOT EXISTS updater_probe (id INT NOT NULL PRIMARY KEY, note VARCHAR(50) NULL);\nINSERT INTO updater_probe (id, note) VALUES (1, 'ok');\n"
    );
    $dbCfg = [
        'driver' => 'mysql', 'host' => $host, 'port' => $port, 'dbname' => $dbName,
        'username' => $dbUser, 'password' => $dbPass, 'charset' => 'utf8mb4',
    ];
    file_put_contents($sandbox . '/config/database.php', "<?php return " . var_export($dbCfg, true) . ";\n");

    $status2 = UpdateService::status($pdo, $sandbox);
    $check('detecta la versión nueva y la migración pendiente', !empty($status2['update_available']) && $status2['pending_migrations'] === ['2099_12_31_prueba_actualizador'], json_encode($status2['pending_migrations']));

    $upd = UpdateService::update(['root' => $sandbox, 'pdo' => $pdo, 'admin_user' => $dbUser, 'admin_pass' => $dbPass]);
    $check('actualización aplicada', !empty($upd['ok']) && ($upd['applied_migrations'] ?? []) === ['2099_12_31_prueba_actualizador'], json_encode($upd));
    $check('la migración creó la tabla y el dato', (int) $pdo->query("SELECT COUNT(*) FROM updater_probe WHERE id = 1 AND note = 'ok'")->fetchColumn() === 1);
    $meta2 = UpdateService::installedInfo($pdo);
    $check('versión registrada pasa a 1.1.2 y la migración queda apuntada', $meta2['installed_version'] === '1.1.2' && in_array('2099_12_31_prueba_actualizador', $meta2['applied_migrations'], true));
    $status3 = UpdateService::status($pdo, $sandbox);
    $check('después de actualizar no quedan pendientes', empty($status3['update_available']) && $status3['pending_migrations'] === []);

    $again = UpdateService::update(['root' => $sandbox, 'pdo' => $pdo, 'admin_user' => $dbUser, 'admin_pass' => $dbPass]);
    $check('repetir la actualización es idempotente', !empty($again['ok']) && str_contains((string) $again['message'], 'ya está en la versión'));

    // Migración defectuosa: no debe registrarse ni cambiar la versión.
    file_put_contents($sandbox . '/config/config.php', "<?php return ['app_version' => '1.1.3'];\n");
    file_put_contents($sandbox . '/db/migrations/2099_12_31_zz_mala.up.sql', "ESTA SENTENCIA NO ES SQL VALIDA;\n");
    $bad = UpdateService::update(['root' => $sandbox, 'pdo' => $pdo, 'admin_user' => $dbUser, 'admin_pass' => $dbPass]);
    $metaBad = UpdateService::installedInfo($pdo);
    $check('migración defectuosa falla sin registrarse ni avanzar versión', empty($bad['ok']) && $metaBad['installed_version'] === '1.1.2' && !in_array('2099_12_31_zz_mala', $metaBad['applied_migrations'], true), (string) ($bad['message'] ?? ''));
} finally {
    $cleanup();
}

$check('sandbox de archivos eliminado', !is_dir($sandbox));
$check('base temporal eliminada', (function () use ($host, $port, $dbUser, $dbPass, $dbName): bool {
    try {
        $p = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $port), $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $stmt = $p->prepare('SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = ?');
        $stmt->execute([$dbName]);
        return (int) $stmt->fetchColumn() === 0;
    } catch (Throwable $e) {
        return false;
    }
})());

echo "\nResultado: {$passed} pasan, {$failed} fallan\n";
exit($failed === 0 ? 0 : 1);
