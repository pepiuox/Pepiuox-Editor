---
author: PepiuoX
branch: main
status: done
---
# Backup de base de datos: módulo web y CLI

## Intent

Crear un módulo específico para hacer copias de seguridad de la base de datos,
utilizable desde el panel y por consola en servidores sin `mysqldump`, y dejar
el respaldo en un formato comprimido y restaurable.

## Qué había

`BackupService::backupDatabase()` volcaba solo tablas base y datos con PDO;
omitía siempre vistas, triggers y rutinas, no hacía escritura atómica y no
exponía metadatos ni avisos. `BackupService::restore()` separaba por `";\n"`,
lo que no entiende cuerpos de triggers/rutinas ni `DELIMITER`.

## Cambio

### Servicio

`app/Services/DatabaseBackupService.php` → `create(?targetPath, ?outputDir, ?PDO)`:

- Lee en una transacción para una instantánea consistente (InnoDB).
- Recorre `SHOW FULL TABLES WHERE Table_type='BASE TABLE'` y para cada una
  escribe `DROP TABLE IF EXISTS`, `SHOW CREATE TABLE` y un `INSERT` por fila
  (NULL, números y cadenas escapadas con `PDO::quote`; UTF-8/utf8mb4).
- Después intenta vistas (`SHOW CREATE VIEW`), triggers (`SHOW CREATE TRIGGER`)
  y funciones/procedimientos (`SHOW CREATE FUNCTION/PROCEDURE`). Si la cuenta
  MySQL no tiene privilegios (`SHOW VIEW`, `TRIGGER`, `SHOW_ROUTINE`), omite el
  objeto, añade un aviso y continúa: el backup de tablas y datos no falla.
- Envuelve triggers y rutinas con `DELIMITER ;; … ;; DELIMITER ;`.
- Escribe primero en `.tmp-xxxx`, cierra gzip, renombra al destino y aplica
  permisos 0640. Si algo falla, borra el temporal y lanza excepción; nunca deja
  un `.sql.gz` a medias.
- Devuelve: `filename`, `path`, `absolute_path`, `size`, `sha256`, `tables`,
  `rows`, `views`, `triggers`, `routines`, `warnings`, `created_at`, `database`.

### Integración con el módulo de copias existente

- `BackupService::backupDatabase()` delega en `DatabaseBackupService::create`.
  Tanto `type=database` como `type=full` usan el volcado nuevo.
- `BackupService::create()` devuelve `warnings`; `BackupsController::create`
  los publica como flash de información tras crear la copia.
- `BackupService::restore()` usa `SqlScriptService::split()` para restaurar
  correctamente `DELIMITER`, triggers, rutinas, cadenas y comentarios.
- La pantalla **Backups** mantiene la opción «Solo BD» (ahora «volcado SQL.gz
  portable») y muestra el comando CLI en la tarjeta de programación.

### CLI

`bin/db-backup.php`:

```bash
php bin/db-backup.php
php bin/db-backup.php --output=C:\copias --keep=14
php bin/db-backup.php --json
```

- Por defecto escribe en `storage/backups/`.
- `--keep=N` conserva solo los N `db_*.sql.gz` más recientes del directorio.
- `--json` devuelve los metadatos completos.
- Sale con código 1 y mensaje en stderr si falla.

## Evidencia

- `php -l` de `DatabaseBackupService.php`, `bin/db-backup.php`,
  `BackupService.php` y `BackupsController.php`: sin errores.
- `php tests/backup/database-backup-test.php` → **16/16**.
  - Crea dos bases temporales `test_pepiuox_bk_*`.
  - Monta tabla InnoDB con comillas, punto y coma, barra invertida, saltos de
    línea, tabuladores, NULL, decimales, fechas y Unicode/emoji; una vista y un
    trigger.
  - Genera el `.sql.gz`: sin `.tmp` residual, tamaño y SHA-256 reales,
    1 tabla / 3 filas / 1 vista / 1 trigger en metadatos.
  - Restaura el volcado en la segunda base con `SqlScriptService::split`:
    vuelven las 3 filas con los valores intactos, la vista y el trigger
    (insertar `'  con espacios  '` guarda `'con espacios'`).
  - Elimina ambas bases y el directorio temporal.
- Volcado real por CLI sobre la base local de desarrollo:
  - **53 tablas, 638 filas**, archivo `.sql.gz` de unos **89,8 KB**, SHA-256
    calculado.
  - `warnings`: las 2 vistas y los 4 triggers se omiten porque
    `web_editor_app` solo tiene SELECT/INSERT/UPDATE/DELETE sobre esa base; el
    backup termina correctamente con avisos, como está diseñado.
  - `--keep=1` en un directorio temporal dejó un solo `db_*.sql.gz`.
- Archivos temporales de prueba eliminados.

## Seguridad y límites

- No usa `shell_exec`, `mysqldump` ni binarios externos: PDO y funciones de
  gzip de PHP.
- No guarda credenciales en el archivo de backup (solo estructura y datos).
- La cuenta de la aplicación con permisos mínimos no puede leer definiciones
  de vistas/triggers/rutinas: se avisa. Para incluirlas, ejecutar con una
  cuenta con `SHOW VIEW`, `TRIGGER` y `SHOW_ROUTINE`, o usar una copia
  completa con esas credenciales.
- El backup no se cifra en reposo; `storage/backups/` queda fuera del
  document root y debe protegerse con permisos del sistema.
