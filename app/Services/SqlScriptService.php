<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Ejecutor de scripts SQL por lotes para el instalador y el actualizador.
 *
 * El proyecto no usa Composer ni un cliente SQL externo en tiempo de ejecución:
 * los .sql se leen y se separan en sentencias respetando cadenas, comillas
 * invertidas y comentarios. No interpreta DELIMITER ni procedimientos
 * almacenados; los volcados y migraciones de esta aplicación no los usan.
 *
 * @package App\Services
 */
final class SqlScriptService
{
    /**
     * Separa un script SQL en sentencias ejecutables.
     *
     * @param string $sql Contenido del script
     * @return array<int, string>
     */
    public static function split(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $length = strlen($sql);
        $single = false;
        $double = false;
        $backtick = false;
        $lineComment = false;
        $blockComment = false;
        $execClose = false;
        $delimiter = ';';
        $delimiterLen = 1;

        for ($i = 0; $i < $length; $i++) {
            $ch = $sql[$i];
            $next = $sql[$i + 1] ?? '';
            $next2 = $sql[$i + 2] ?? '';

            if ($lineComment) {
                if ($ch === "\n") {
                    $lineComment = false;
                    $buffer .= "\n";
                }
                continue;
            }
            if ($blockComment) {
                if ($ch === '*' && $next === '/') {
                    $blockComment = false;
                    $buffer .= ' ';
                    $i++;
                }
                continue;
            }

            // Directiva DELIMITER del cliente mysql (para triggers, funciones
            // y procedimientos). Solo se reconoce al principio de una línea y
            // fuera de cadenas/comentarios.
            if (($i === 0 || $sql[$i - 1] === "\n") && trim($buffer) === ''
                && preg_match('/^DELIMITER[ \t]+(\S+)[ \t]*(?:\r?\n|$)/i', substr($sql, $i), $dm)) {
                $delimiter = $dm[1];
                $delimiterLen = strlen($delimiter);
                $buffer = '';
                $i += strlen($dm[0]) - 1;
                continue;
            }

            if ($execClose && $ch === '*' && $next === '/') {
                $execClose = false;
                $i++;
                continue;
            }

            if ($single || $double || $backtick) {
                $buffer .= $ch;
                $quote = $single ? "'" : ($double ? '"' : '`');

                if ($ch === '\\' && !$backtick && $i + 1 < $length) {
                    $buffer .= $sql[++$i];
                    continue;
                }
                if ($ch === $quote) {
                    if ($next === $quote) {
                        $buffer .= $sql[++$i];
                        continue;
                    }
                    if ($single) {
                        $single = false;
                    } elseif ($double) {
                        $double = false;
                    } else {
                        $backtick = false;
                    }
                }
                continue;
            }

            // Los volcados de este proyecto usan también «--]» y «--═» como
            // comentarios de línea; se tratan todos los «--» fuera de cadenas.
            if ($ch === '-' && $next === '-') {
                $lineComment = true;
                $i++;
                continue;
            }
            if ($ch === '#') {
                $lineComment = true;
                continue;
            }
            // Comentarios ejecutables de MySQL/MariaDB: /*!50001 … */ y
            // /*M!100616 … */. Su contenido sí es SQL y debe ejecutarse.
            // Excepción: /*M!999999\- enable the sandbox mode */ es una
            // directiva del cliente mariadb-dump, no SQL; se descarta entera.
            if ($ch === '/' && $next === '*' && $next2 === 'M' && ($sql[$i + 10] ?? '') === '\\') {
                $blockComment = true;
                $i++;
                continue;
            }
            if ($ch === '/' && $next === '*' && ($next2 === '!' || ($next2 === 'M' && ($sql[$i + 3] ?? '') === '!'))) {
                $i += $next2 === '!' ? 2 : 3;
                while ($i + 1 < $length && ctype_digit($sql[$i + 1])) {
                    $i++;
                }
                $execClose = true;
                continue;
            }
            if ($ch === '/' && $next === '*') {
                $blockComment = true;
                $i++;
                continue;
            }
            if ($ch === "'") {
                $single = true;
                $buffer .= $ch;
                continue;
            }
            if ($ch === '"') {
                $double = true;
                $buffer .= $ch;
                continue;
            }
            if ($ch === '`') {
                $backtick = true;
                $buffer .= $ch;
                continue;
            }

            if ($delimiter !== '' && substr($sql, $i, $delimiterLen) === $delimiter) {
                $statement = trim($buffer);
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                $buffer = '';
                $i += $delimiterLen - 1;
                continue;
            }

            $buffer .= $ch;
        }

        $statement = trim($buffer);
        if ($statement !== '') {
            $statements[] = $statement;
        }

        return $statements;
    }

    /**
     * Ejecuta un archivo SQL sentencia a sentencia.
     *
     * @param PDO                  $pdo         Conexión con permisos suficientes
     * @param string               $path        Archivo .sql legible
     * @param array<int, int>      $skipCodes   Códigos MySQL idempotentes que se omiten
     * @param callable|null        $onStatement Callback opcional(int $index, string $sql, string $status)
     * @param bool                 $skipDrops   Omite DROP … IF EXISTS (instalación sobre base vacía)
     * @return array{applied: int, skipped: int}
     */
    public static function runFile(PDO $pdo, string $path, array $skipCodes = [], ?callable $onStatement = null, bool $skipDrops = false): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('No se encontró el script SQL: ' . basename($path));
        }

        $statements = self::split((string) file_get_contents($path));
        $applied = 0;
        $skipped = 0;

        foreach ($statements as $index => $statement) {
            // En una base recién creada y vacía los DROP … IF EXISTS del volcado
            // son innecesarios y exigen privilegios extra (DROP, ALTER ROUTINE).
            if ($skipDrops && preg_match('/^DROP\s+(FUNCTION|PROCEDURE|EVENT)\s+IF\s+EXISTS\b/i', $statement)) {
                $skipped++;
                if ($onStatement) {
                    $onStatement($index + 1, $statement, 'skipped');
                }
                continue;
            }
            try {
                $pdo->exec($statement);
                $applied++;
                if ($onStatement) {
                    $onStatement($index + 1, $statement, 'applied');
                }
            } catch (PDOException $e) {
                $code = (int) ($e->errorInfo[1] ?? 0);
                if (in_array($code, $skipCodes, true)) {
                    $skipped++;
                    if ($onStatement) {
                        $onStatement($index + 1, $statement, 'skipped');
                    }
                    continue;
                }
                throw new RuntimeException(
                    'Error en ' . basename($path) . ', sentencia ' . ($index + 1) . ': ' . $e->getMessage(),
                    0,
                    $e
                );
            }
        }

        return ['applied' => $applied, 'skipped' => $skipped];
    }
}
