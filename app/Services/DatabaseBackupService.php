<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Copia de seguridad lógica de la base de datos, portable y sin mysqldump.
 *
 * Genera un volcado SQL comprimido con gzip que contiene:
 *  - Estructura y datos de todas las tablas base (CREATE TABLE + INSERT).
 *  - Vistas, triggers, funciones y procedimientos si la cuenta MySQL tiene
 *    privilegios para leerlos (SHOW VIEW / TRIGGER / SHOW_ROUTINE). Si no,
 *    continúa con las tablas y devuelve un aviso; nunca falla por una vista.
 *
 * La escritura es atómica: primero se vuelca a .tmp y solo se renombra al
 * destino cuando termina correctamente. Se lee dentro de una transacción para
 * obtener una instantánea consistente en tablas InnoDB.
 *
 * @package App\Services
 */
final class DatabaseBackupService
{
    /**
     * @param string|null $targetPath Ruta final .sql.gz; si es null se genera en $outputDir
     * @param string|null $outputDir  Directorio para el nombre automático
     * @param PDO|null    $pdo        Conexión; por defecto la de la aplicación
     * @return array{filename:string, path:string, absolute_path:string, size:int, sha256:string,
     *               tables:int, rows:int, views:int, triggers:int, routines:int,
     *               warnings:array<int,string>, created_at:string, database:string}
     */
    public static function create(?string $targetPath = null, ?string $outputDir = null, ?PDO $pdo = null): array
    {
        $pdo = $pdo ?? \App\Core\Database::connection();
        $outputDir = $outputDir ?? (defined('ROOT_PATH') ? ROOT_PATH . '/storage/backups' : dirname(__DIR__, 2) . '/storage/backups');
        if (!is_dir($outputDir) && !@mkdir($outputDir, 0775, true) && !is_dir($outputDir)) {
            throw new RuntimeException('No se pudo crear el directorio de backups: ' . $outputDir);
        }
        if ($targetPath === null) {
            $name = 'db_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4));
            $targetPath = rtrim($outputDir, '/\\') . '/' . $name . '.sql.gz';
        }
        $filename = basename($targetPath);
        $tmpPath = $targetPath . '.tmp-' . bin2hex(random_bytes(4));
        $warnings = [];
        $createdAt = date('c');

        $database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
        if ($database === '') {
            throw new RuntimeException('La conexión no tiene una base de datos seleccionada.');
        }

        $gz = @gzopen($tmpPath, 'wb9');
        if ($gz === false) {
            throw new RuntimeException('No se pudo abrir el archivo de backup para escritura.');
        }

        $write = static function (string $text) use ($gz): void {
            if ($text === '') {
                return;
            }
            $ok = gzwrite($gz, $text);
            if ($ok === false) {
                throw new RuntimeException('Error escribiendo el archivo de backup (disco lleno o sin permisos).');
            }
        };
        $ident = static fn (string $name): string => '`' . str_replace('`', '``', $name) . '`';

        $tables = 0;
        $rows = 0;
        $views = 0;
        $triggers = 0;
        $routines = 0;
        $inTransaction = false;

        try {
            try {
                if (!$pdo->inTransaction()) {
                    $inTransaction = $pdo->beginTransaction();
                }
            } catch (Throwable $e) {
                $inTransaction = false;
            }

            $write("-- PePiuoX Editor · copia de seguridad lógica de base de datos\n");
            $write('-- Base de datos: ' . $database . "\n");
            $write('-- Generado: ' . $createdAt . " UTC\n");
            $write("-- Restaurar con: mysql -u USUARIO -p BASE < archivo.sql\n\n");
            $write("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

            // ── Tablas base ───────────────────────────────────────────
            $tableRows = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
            foreach ($tableRows as $meta) {
                $table = (string) $meta[0];
                $quotedTable = $ident($table);
                $create = $pdo->query('SHOW CREATE TABLE ' . $quotedTable)->fetch(PDO::FETCH_NUM);
                if (!$create || empty($create[1])) {
                    $warnings[] = 'No se pudo leer la estructura de ' . $table . '.';
                    continue;
                }
                $write("-- Tabla " . $table . "\n");
                $write('DROP TABLE IF EXISTS ' . $quotedTable . ";\n");
                $write(rtrim((string) $create[1], "; \r\n") . ";\n\n");

                $stmt = $pdo->query('SELECT * FROM ' . $quotedTable);
                while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
                    $values = [];
                    foreach ($row as $value) {
                        if ($value === null) {
                            $values[] = 'NULL';
                        } elseif (is_int($value) || is_float($value)) {
                            $values[] = (string) $value;
                        } else {
                            $values[] = $pdo->quote((string) $value);
                        }
                    }
                    $write('INSERT INTO ' . $quotedTable . ' VALUES (' . implode(',', $values) . ");\n");
                    $rows++;
                }
                $stmt->closeCursor();
                $write("\n");
                $tables++;
            }

            // ── Vistas ────────────────────────────────────────────────
            try {
                $viewRows = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'VIEW'")->fetchAll(PDO::FETCH_NUM);
                foreach ($viewRows as $meta) {
                    $view = (string) $meta[0];
                    try {
                        $create = $pdo->query('SHOW CREATE VIEW ' . $ident($view))->fetch(PDO::FETCH_NUM);
                        if (!$create || empty($create[1])) {
                            continue;
                        }
                        $write("-- Vista " . $view . "\n");
                        $write('DROP VIEW IF EXISTS ' . $ident($view) . ";\n");
                        $write(rtrim((string) $create[1], "; \r\n") . ";\n\n");
                        $views++;
                    } catch (Throwable $e) {
                        $warnings[] = 'Vista omitida por permisos: ' . $view . '.';
                    }
                }
            } catch (Throwable $e) {
                $warnings[] = 'No se pudieron enumerar las vistas: ' . $e->getMessage();
            }

            // ── Triggers ──────────────────────────────────────────────
            try {
                $triggerRows = $pdo->query('SHOW TRIGGERS')->fetchAll(PDO::FETCH_ASSOC);
                foreach ($triggerRows as $triggerMeta) {
                    $trigger = (string) ($triggerMeta['Trigger'] ?? '');
                    if ($trigger === '') {
                        continue;
                    }
                    try {
                        $create = $pdo->query('SHOW CREATE TRIGGER ' . $ident($trigger))->fetch(PDO::FETCH_ASSOC);
                        $sql = (string) ($create['SQL Original Statement'] ?? '');
                        if ($sql === '') {
                            continue;
                        }
                        $write("-- Trigger " . $trigger . "\nDELIMITER ;;\n");
                        $write('DROP TRIGGER IF EXISTS ' . $ident($trigger) . ";;\n");
                        $write(rtrim($sql, "; \r\n") . ";;\nDELIMITER ;\n\n");
                        $triggers++;
                    } catch (Throwable $e) {
                        $warnings[] = 'Trigger omitido por permisos: ' . $trigger . '.';
                    }
                }
            } catch (Throwable $e) {
                $warnings[] = 'No se pudieron enumerar los triggers: ' . $e->getMessage();
            }

            // ── Funciones y procedimientos ────────────────────────────
            foreach ([['PROCEDURE', 'SHOW PROCEDURE STATUS WHERE Db = DATABASE()', 'SHOW CREATE PROCEDURE'], ['FUNCTION', 'SHOW FUNCTION STATUS WHERE Db = DATABASE()', 'SHOW CREATE FUNCTION']] as [$kind, $listSql, $showSql]) {
                try {
                    $routineRows = $pdo->query($listSql)->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($routineRows as $routineMeta) {
                        $routine = (string) ($routineMeta['Name'] ?? '');
                        if ($routine === '') {
                            continue;
                        }
                        try {
                            $create = $pdo->query($showSql . ' ' . $ident($routine))->fetch(PDO::FETCH_NUM);
                            $sql = (string) ($create[1] ?? '');
                            if ($sql === '') {
                                continue;
                            }
                            $write('-- ' . ucfirst(strtolower($kind)) . ' ' . $routine . "\nDELIMITER ;;\n");
                            $write('DROP ' . $kind . ' IF EXISTS ' . $ident($routine) . ";;\n");
                            $write(rtrim($sql, "; \r\n") . ";;\nDELIMITER ;\n\n");
                            $routines++;
                        } catch (Throwable $e) {
                            $warnings[] = $kind . ' omitido por permisos: ' . $routine . '.';
                        }
                    }
                } catch (Throwable $e) {
                    $warnings[] = 'No se pudieron enumerar ' . strtolower($kind) . 's: ' . $e->getMessage();
                }
            }

            $write("SET FOREIGN_KEY_CHECKS=1;\nSET UNIQUE_CHECKS=1;\n");
            // Cierre explícito del gzip antes de calcular tamaño/hash.
            gzclose($gz);
            $gz = null;

            if ($inTransaction && $pdo->inTransaction()) {
                $pdo->commit();
            }
            if (!@rename($tmpPath, $targetPath)) {
                throw new RuntimeException('No se pudo mover el backup temporal a su destino final.');
            }
            @chmod($targetPath, 0640);
        } catch (Throwable $e) {
            if (is_resource($gz)) {
                @gzclose($gz);
            }
            if ($inTransaction && $pdo->inTransaction()) {
                try {
                    $pdo->rollBack();
                } catch (Throwable $ignored) {
                }
            }
            @unlink($tmpPath);
            throw $e;
        }

        $size = (int) filesize($targetPath);
        if ($size <= 0) {
            @unlink($targetPath);
            throw new RuntimeException('El archivo de backup quedó vacío.');
        }

        return [
            'filename' => $filename,
            'path' => $targetPath,
            'absolute_path' => realpath($targetPath) ?: $targetPath,
            'size' => $size,
            'sha256' => (string) hash_file('sha256', $targetPath),
            'tables' => $tables,
            'rows' => $rows,
            'views' => $views,
            'triggers' => $triggers,
            'routines' => $routines,
            'warnings' => array_values(array_unique($warnings)),
            'created_at' => $createdAt,
            'database' => $database,
        ];
    }
}
