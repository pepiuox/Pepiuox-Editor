---
author: PepiuoX
branch: main
status: done
---
# Instalador web/CLI y actualizador de plataforma (solo Super admin)

## Intent

Crear un módulo de instalación que funcione tanto desde el navegador como por
consola para entornos con o sin terminal, y un módulo de actualización que se
ejecute al desplegar una versión nueva. La actualización solo puede realizarla
el rol **Super admin**.

## Arquitectura

### Servicios compartidos

| Archivo | Responsabilidad |
| --- | --- |
| `app/Services/SqlScriptService.php` | Separa y ejecuta scripts SQL: cadenas, comillas invertidas, comentarios `--`, `#`, `/* */`, directivas `DELIMITER`, comentarios ejecutables `/*! … */` y `/*M! … */`. Ignora la directiva de sandbox de `mariadb-dump`. |
| `app/Services/InstallerService.php` | Requisitos reales de escritura, creación/importación de base, primer Super admin, `.env` 0600 con `APP_KEY`/`CRON_TOKEN`, registro de versión y `storage/.installed`. |
| `app/Services/UpdateService.php` | Estado versión código vs. registrada, descubrimiento de `.up.sql`, aplicación idempotente con conexión de esquema, registro en `settings` (`group=system`) y bloqueo `storage/.update.lock`. |

### Instalación

- **CLI:** `bin/install.php`.
  - Opciones: `--db-host`, `--db-port`, `--db-name`, `--db-user`, `--db-pass`,
    `--site-url`, `--admin-user`, `--admin-email`, `--admin-pass`, `--yes`,
    `--status`, `--help`.
  - Si faltan datos y hay terminal interactiva, pregunta; contraseñas ocultas en
    Unix. `DB_PASSWORD` / `INSTALL_ADMIN_PASSWORD` como alternativa.
  - Valida todo antes de conectar; pide confirmación salvo `--yes`.
- **Web:** `install.php` + `public/install.php` (proxy para document root público).
  - Guardas: token de un solo uso (`--make-token` o `INSTALL_TOKEN`), solo
    loopback salvo `--allow-remote` / `INSTALL_ALLOW_REMOTE=1`, máximo 20
    intentos fallidos, caducidad de una hora para token en archivo.
  - Formulario con MySQL, URL pública, usuario/correo/contraseña (mínimo 12,
    repetida) del Super admin.
  - Al terminar escribe `storage/.installed`; las peticiones posteriores
    responden `410 Gone`.
- **Comportamiento común:**
  - Requisitos: PHP ≥ 8.2 y extensiones `pdo_mysql`, `mbstring`, `json`,
    `openssl`, `fileinfo`, `gd`, `curl`, `zip`; escritura real en `storage/`,
    `uploads/`, `01-TOOLS/mysql/`.
  - Esquema: `db/install/initial_database.sql` (preferido) o `db/db-full.sql`.
    Si la base está vacía se importa; si ya tiene tablas de la plataforma se
    conserva. Tablas ajenas → error.
  - Base vacía: se omiten `DROP FUNCTION/PROCEDURE/EVENT IF EXISTS` para no
    exigir `ALTER ROUTINE`; el resto del volcado se ejecuta íntegro (tablas,
    vistas, triggers, funciones, procedimientos).
  - Super admin solo se crea si no hay ninguno activo (`password_hash` coste 12).
  - `.env`: actualiza `DB_*`, `APP_URL`, `APP_DEBUG=false`, `SESSION_SECURE`
    según esquema; conserva claves existentes; genera `APP_KEY` (64 hex) y
    `CRON_TOKEN` si faltan; permisos 0600.
  - Registra `installed_version`, `applied_migrations` (todas las empaquetadas,
    porque el esquema base ya las incluye), `installed_at`, `updated_at`.

### Actualización

- **Web:** `GET /admin/updates` y `POST /admin/updates/run` con
  `UpdatesController`. Enlace «Actualizaciones» en el sidebar solo si el rol es
  `Super admin`.
  - `UpdatesController::requireSuperAdmin()` exige sesión, rol de sesión y rol
    real del usuario en base de datos iguales a `Super admin`.
  - El mapa `config/permissions.php` exige `updates.manage` (solo lo concede el
    bypass de Super admin).
  - `run()` exige CSRF, aplica y registra en `audit_logs`
    (`platform_updated` / `platform_update_failed`).
  - Las migraciones se aplican con la **misma cuenta MySQL de la aplicación**
    (`DB_USER`), como en Hostinger y hostings compartidos. No hay formulario ni
    variable de `root`. Si la cuenta fue recortada y no tiene permisos de
    esquema sobre su base, la actualización falla cerrada explicando el permiso
    que falta.
- **CLI:** `bin/update.php`.
  - `--status` solo lectura.
  - Para actualizar exige `--super-admin=USUARIO_O_CORREO` de un Super admin
    activo en base de datos; si no, termina con error antes de tocar nada.
  - `--dry-run` muestra el plan sin escribir; `--yes` confirma; sin `--yes` y
    con terminal interactiva pregunta.
  - `--adopt` registra la versión actual como línea base sin ejecutar SQL
    (para bases anteriores al actualizador).
- **Algoritmo:**
  - `config/config.php → app_version` es la versión del código desplegado.
  - Migraciones pendientes = `db/migrations/*.up.sql` cuyo id no está en
    `settings.system.applied_migrations`.
  - Se aplican en orden con códigos idempotentes `1060, 1061, 1022, 1091, 1826`.
  - Cada migración se registra al terminar; si falla una, las anteriores quedan
    registradas, la defectuosa no, y la versión no avanza.
  - Si la versión registrada es mayor que el código, se rechaza la marcha atrás.
  - Repetir la actualización sin cambios es idempotente.
  - Nunca descarga código ni ejecuta `.down.sql`.

### Empaquetado

`01-TOOLS/despliegue/build-backup.php` añade `bin` a la lista blanca para que
los scripts CLI viajen en el paquete de producción.

## Evidencia

### Sintaxis

`php -l` de los tres servicios, controlador, vista, `bin/install.php`,
`bin/update.php`, `install.php`, rutas, permisos, sidebar y empaquetador: sin
errores. `git diff --check` sin avisos.

### Prueba de integración aislada

`php tests/instalacion/instalador-updater-test.php` → **26 pasan, 0 fallan**.
Crea una base temporal `test_pepiuox_inst_*` (el usuario de la app tiene
permisos sobre `test_%`), un sandbox de archivos y lo elimina todo al final:

- Separador SQL: cadenas con `;`, comentarios, `DELIMITER ;;`;
  `initial_database.sql` → 817 sentencias, 0 `DELIMITER` sueltos, 4 triggers,
  2 vistas, 2 funciones y 3 procedimientos.
- Instalación real: requisitos OK, esquema importado (≥ 50 tablas), Super admin
  creado con rol y contraseña verificables, versión 1.1.1 y 7 migraciones
  marcadas, `.env` con base temporal, `APP_URL` y `APP_KEY` de 64 hex.
- Estado inicial al día, sin pendientes.
- Versión simulada 1.1.2 + migración `2099_12_31_prueba_actualizador`: detecta
  pendiente, aplica, crea tabla y dato, registra versión y migración; repetir
  no cambia nada.
- Migración defectuosa `2099_12_31_zz_mala`: falla sin registrarse y sin
  avanzar la versión registrada (queda 1.1.2).
- Sandbox de archivos y base temporal eliminados.

### CLI

- `php bin/install.php --status` → `Instalada: no`, `Requisitos: OK`.
- `php bin/update.php --status` → código 1.1.1, base local sin registrar,
  7 migraciones pendientes (solo lectura; la base real no se tocó).
- `php bin/update.php --yes` sin `--super-admin` → exit 2, mensaje de falta de
  autorización.
- `php bin/update.php --super-admin=manager --yes` → exit 1, usuario no
  autorizado.
- `php bin/update.php --super-admin=admin --dry-run` → exit 0, operador
  autorizado Super admin, simulación sin escribir; el estado real siguió sin
  registrar.

### Web

- `GET /install.php` sin token → **403**. `php install.php --make-token` →
  token de 48 hex; `GET /install.php?token=…` → **200** con campos de base,
  URL pública, usuario/correo/contraseñas del Super admin.
- `POST` con contraseñas distintas → **200** con error «no coinciden», sin
  crear `storage/.installed` ni base.
- `GET /admin/updates` con sesión Super admin → **200**, muestra versiones,
  migraciones pendientes, aviso de instalación anterior y formulario.
- `GET /admin/updates` y `POST /admin/updates/run` con sesión cuyo rol no es
  Super admin → **403**, «Solo el Super admin puede actualizar la plataforma».
  La base real permaneció sin registro de versión y sin cambios.
- El token y los archivos temporales de prueba se eliminaron.

## Limitaciones y alcance

- El actualizador **no descarga código**; el paquete nuevo se despliega primero
  y después se ejecuta la actualización de base/versión.
- Las migraciones que cambian esquema usan la cuenta MySQL de la aplicación
  (`DB_USER`). En Hostinger y hostings compartidos esa cuenta tiene permisos
  sobre su base; si se recortó a solo DML, el actualizador falla cerrado y lo
  explica. No se necesita `root` ni una segunda cuenta.
- La instalación web necesita token; en entornos sin terminal se puede definir
  `INSTALL_TOKEN` y `INSTALL_ALLOW_REMOTE=1` en las variables del hosting.
- Un paquete `--sin-db` no incluye SQL y no sirve para instalar una base vacía.
