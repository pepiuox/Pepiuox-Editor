<?php

declare(strict_types=1);

/**
 * Prueba de integración del backup lógico de base de datos.
 *
 * Crea dos bases temporales test_*: en una monta tablas, datos difíciles
 * (comillas, punto y coma, saltos de línea, Unicode, NULL), una vista y un
 * trigger; genera el .sql.gz con DatabaseBackupService y lo restaura en la
 * segunda base para comprobar que los datos vuelven íntegros. Limpia todo.
 *
 * Uso: php tests/backup/database-backup-test.php
 *
 * @package Tests
 */

$root = dirname(__DIR__, 2);
require $root . '/config/env.php';
load_env_file($root . '/01-TOOLS/mysql/.env');
require $root . '/app/Services/SqlScriptService.php';
require $root . '/app/Services/DatabaseBackupService.php';

use App\Services\DatabaseBackupService;
use App\Services\SqlScriptService;

$passed = 0;
$failed = 0;
$check = static function (string $name, bool $ok, string $detail = '') use (&$passed, &$failed): void {
    $ok ? $passed++ : $failed++;
    echo ($ok ? '  OK    ' : '  FALLO ') . $name . ($ok || $detail === '' ? '' : ' -> ' . $detail) . "\n";
};

$host = (string) env('DB_HOST', '127.0.0.1');
$port = (int) env('DB_PORT', '3306');
$user = (string) env('DB_USER', '');
$pass = (string) env('DB_PASSWORD', '');
if ($user === '' || $pass === '') {
    fwrite(STDERR, "Faltan credenciales DB_*.\n");
    exit(1);
}

$suffix = bin2hex(random_bytes(4));
$dbSource = 'test_pepiuox_bk_' . $suffix;
$dbTarget = 'test_pepiuox_bk_r_' . $suffix;
$tempDir = __DIR__ . '/_tmp_' . $suffix;
$pdo = null;
$pdo2 = null;
$cleanup = static function () use (&$pdo, &$pdo2, $dbSource, $dbTarget, $tempDir): void {
    foreach ([$dbSource, $dbTarget] as $db) {
        try {
            if ($pdo instanceof PDO) {
                $pdo->exec('DROP DATABASE IF EXISTS `' . $db . '`');
            }
        } catch (Throwable $e) {
        }
    }
    if (is_dir($tempDir)) {
        foreach (glob($tempDir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($tempDir);
    }
};

try {
    mkdir($tempDir, 0775, true);
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $port),
        $user,
        $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $pdo->exec('DROP DATABASE IF EXISTS `' . $dbSource . '`');
    $pdo->exec('DROP DATABASE IF EXISTS `' . $dbTarget . '`');
    $pdo->exec('CREATE DATABASE `' . $dbSource . '` CHARACTER SET utf8mb4');
    $pdo->exec('CREATE DATABASE `' . $dbTarget . '` CHARACTER SET utf8mb4');
    $pdo->exec('USE `' . $dbSource . '`');

    $pdo->exec("CREATE TABLE `bk_items` (
        `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `name` VARCHAR(100) NOT NULL,
        `note` TEXT NULL,
        `price` DECIMAL(10,2) NOT NULL,
        `created_at` DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $ins = $pdo->prepare('INSERT INTO bk_items (name, note, price, created_at) VALUES (?, ?, ?, ?)');
    $ins->execute(["O'Brien", "línea 1\nlínea 2; con punto y coma \\ y comilla \"", 19.95, '2026-01-02 03:04:05']);
    $ins->execute(['Acentos y símbolos: ñ á é í ó ú ü € 😀', null, 0.00, '2026-02-03 04:05:06']);
    $ins->execute(["back\\slash", "tabla\tcon\ttabulador", 1234.56, '2026-03-04 05:06:07']);

    $pdo->exec('CREATE VIEW `bk_items_view` AS SELECT id, name, price FROM bk_items');
    $pdo->exec("CREATE TRIGGER `bk_items_trim` BEFORE INSERT ON `bk_items` FOR EACH ROW SET NEW.name = TRIM(NEW.name)");

    $result = DatabaseBackupService::create(null, $tempDir, $pdo);
    $check('devuelve archivo .sql.gz existente', is_file($result['path']) && str_ends_with($result['path'], '.sql.gz'));
    $check('no quedan temporales .tmp', glob($tempDir . '/*.tmp-*') === []);
    $check('tamaño y sha256 reales', $result['size'] === filesize($result['path']) && $result['sha256'] === hash_file('sha256', $result['path']));
    $check('metadatos: 1 tabla, 3 filas, 1 vista y 1 trigger', $result['tables'] === 1 && $result['rows'] === 3 && $result['views'] === 1 && $result['triggers'] === 1, json_encode($result));
    $check('la base de datos de origen es la temporal', $result['database'] === $dbSource);

    $sql = gzdecode((string) file_get_contents($result['path']));
    $check('gzip válido con cabecera SQL y SET', is_string($sql) && str_contains($sql, 'CREATE TABLE `bk_items`') && str_contains($sql, 'SET FOREIGN_KEY_CHECKS=0'));
    $check('incluye datos con comillas, saltos de línea y Unicode', str_contains($sql, 'Brien') && str_contains($sql, 'línea 1') && str_contains($sql, 'línea 2; con punto y coma') && str_contains($sql, '😀'));
    $check('incluye la vista y el trigger con DELIMITER', str_contains($sql, 'CREATE') && str_contains($sql, 'VIEW `bk_items_view`') && str_contains($sql, 'TRIGGER `bk_items_trim`') && str_contains($sql, 'DELIMITER ;;'));

    // Restaurar en la segunda base con el separador del proyecto.
    $pdo2 = new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $dbTarget),
        $user,
        $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $statements = SqlScriptService::split($sql);
    $executed = 0;
    foreach ($statements as $statement) {
        $pdo2->exec($statement);
        $executed++;
    }
    $check('el volcado se restaura sentencia a sentencia', $executed > 5, (string) $executed);
    $rows = $pdo2->query('SELECT id, name, note, price, created_at FROM bk_items ORDER BY id')->fetchAll();
    $check('se restauran las 3 filas', count($rows) === 3, (string) count($rows));
    $check('se conservan comillas, punto y coma, barra y saltos de línea', $rows[0]['name'] === "O'Brien" && str_contains((string) $rows[0]['note'], '; con punto y coma \\ y comilla "') && str_contains((string) $rows[0]['note'], "\n"));
    $check('se conserva Unicode y el NULL', $rows[1]['name'] === 'Acentos y símbolos: ñ á é í ó ú ü € 😀' && $rows[1]['note'] === null);
    $check('se conservan decimales y fechas', $rows[2]['price'] === '1234.56' && $rows[0]['created_at'] === '2026-01-02 03:04:05');
    $views = $pdo2->query("SHOW FULL TABLES WHERE Table_type = 'VIEW'")->fetchAll(PDO::FETCH_NUM);
    $check('la vista se restaura', count($views) === 1 && $views[0][0] === 'bk_items_view');
    $pdo2->exec("INSERT INTO bk_items (name, note, price, created_at) VALUES ('  con espacios  ', NULL, 1.00, NOW())");
    $check('el trigger restaurado sigue funcionando', $pdo2->query("SELECT name FROM bk_items WHERE price = 1.00")->fetchColumn() === 'con espacios');
} finally {
    $cleanup();
}

$check('directorio temporal eliminado', !is_dir($tempDir));

echo "\nResultado: {$passed} pasan, {$failed} fallan\n";
exit($failed === 0 ? 0 : 1);
