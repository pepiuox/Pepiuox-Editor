# Credenciales de MySQL

Este archivo cuenta **cómo está montado el acceso a la base y cómo rotarlo**. No contiene ninguna
contraseña: las credenciales viven en `01-TOOLS/mysql/.env`, que git ignora.

> Última revisión: **2026-12-08**. La versión anterior describía un estado que ya no era cierto
> (decía que la aplicación usaba `web_editor_app` cuando en realidad estaba conectada como
> superusuario, y que la contraseña de `root` funcionaba). Lo que sigue está comprobado en esta
> máquina, no copiado.

## Dónde viven

En `01-TOOLS/mysql/.env`, **nunca** en `config/database.php`, que sí se confirma en git.

## Las cuentas, y qué es cada una

| Cuenta | Hosts | Para qué | Privilegios | La usa |
|--------|-------|----------|-------------|--------|
| `web_editor_app` | `localhost`, `127.0.0.1` | **La aplicación**: es el valor de `DB_USER`. | `SELECT, INSERT, UPDATE, DELETE` sobre `editor_pepiuox`.* | El panel y la web pública |
| `pepiuox` | `%` | Administración de MySQL: consola, importar volcados, migraciones y el constructor del paquete. | **`ALL PRIVILEGES ON *.*` con `GRANT OPTION`** | Nadie en la aplicación |
| `root` | `localhost`, `127.0.0.1`, `::1`, equipo | Cuenta del **servidor**, no del proyecto: sirve a todas las bases de la máquina. | Superusuario | phpMyAdmin, herramientas del sistema |

### Por qué la aplicación no usa `pepiuox`

Porque un superusuario conectado desde el panel web convierte cualquier fallo de validación en un
`DROP DATABASE`. La aplicación solo necesita leer y escribir filas: nunca crea ni altera esquema.
Las migraciones las corre una persona con la cuenta de administración, a mano.

Consecuencia práctica, y está en el código: **la cuenta de la aplicación no tiene `SHOW VIEW` a
propósito**. `BackupService` lo explica en su comentario y trabaja sin ella, copiando solo tablas
base y avisando de las vistas que omite. Si alguien "da permisos de más para que la copia funcione",
está rompiendo esta decisión.

### `pepiuox` es un superusuario alcanzable por red

`ALL PRIVILEGES … WITH GRANT OPTION` sobre `*.*` y con host `%` (cualquier origen). Es cómodo para
trabajar y es la superficie más grande de esta instalación: quien obtenga esa contraseña puede crear
usuarios y leer todas las bases de la máquina. Si esta máquina deja de ser solo de desarrollo, esa
cuenta debería pasar a un host concreto (`localhost`) y perder el `GRANT OPTION`.

## En hosting compartido (Hostinger, cPanel, Plesk)

Todo lo anterior describe **esta máquina de desarrollo**. En un alquiler
compartido el reparto es distinto y más sencillo:

- **Una base y un usuario.** Se crean desde el panel del hosting. El nombre de
  la base y el del usuario llevan prefijo del proveedor (`u123456789_pepiuox`).
- **Ese usuario tiene todos los permisos sobre su propia base.** No es un
  superusuario: no ve las bases de nadie más ni el esquema del sistema. Por eso
  aquí **no se crea un segundo usuario ni se recortan permisos**: el alcance ya
  lo limita el proveedor, y sin esos permisos no podría importar el volcado.
- **No existe `root`.** `DB_ROOT_USER` y `DB_ROOT_PASSWORD` se quedan vacías. La
  aplicación nunca las usa.
- **Las migraciones las corre ese mismo usuario**, que sí puede crear y alterar
  tablas dentro de su base: `php db/migrations/apply.php`.
- **Colación:** el esquema usa `utf8mb4_uca1400_ai_ci`, de MariaDB 11+. Si el
  hosting solo da MySQL 8, hay que cambiarla por `utf8mb4_unicode_ci` en
  `db/install/initial_database.sql` antes de importar.

En resumen: en hosting, `DB_USER` y `DB_PASSWORD` son **el único par de
credenciales de base** que existe, y es el correcto.

## Cómo crear la cuenta de la aplicación

```sql
CREATE USER 'web_editor_app'@'localhost' IDENTIFIED BY 'una-contraseña-larga-y-aleatoria';
CREATE USER 'web_editor_app'@'127.0.0.1' IDENTIFIED BY 'una-contraseña-larga-y-aleatoria';
GRANT SELECT, INSERT, UPDATE, DELETE ON `editor_pepiuox`.* TO 'web_editor_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON `editor_pepiuox`.* TO 'web_editor_app'@'127.0.0.1';
FLUSH PRIVILEGES;
```

Los dos hosts son dos filas distintas del mismo usuario, para que no dependa de cómo el servidor
resuelva los nombres. La contraseña se genera **sin comillas, `=`, `#` ni espacios**: son los
caracteres que rompen un `.env` y una consola.

Después, `DB_USER=web_editor_app` y `DB_PASSWORD=<la nueva>` en el `.env`.

### Comprobar que de verdad es mínima

Un usuario "con permisos mínimos" que puede hacer DDL no tiene permisos mínimos. Se comprueba así
desde PHP, y las cinco tienen que fallar:

```php
$app->exec('CREATE TABLE `__prueba` (`id` int)');   // Access denied
$app->exec('DROP TABLE IF EXISTS `__prueba`');      // Access denied
$app->exec('ALTER TABLE `users` ADD COLUMN `x` int'); // Access denied
$app->exec('CREATE DATABASE `__prueba`');           // Access denied
$app->exec("GRANT SELECT ON `editor_pepiuox`.* TO 'web_editor_app'@'127.0.0.1'"); // Access denied
```

Comprobado el 2026-12-08 con la cuenta nueva: las cinco denegadas, y a la vez conecta, lee,
`SHOW FULL TABLES` responde y el panel entra con un login real.

## Cómo rotar la contraseña de la aplicación

1. Genera una contraseña larga y aleatoria sin `'`, `"`, `\`, `=`, `#` ni espacios.
2. Cámbiala en las dos filas:
   ```sql
   ALTER USER 'web_editor_app'@'localhost'   IDENTIFIED BY 'la-nueva';
   ALTER USER 'web_editor_app'@'127.0.0.1'   IDENTIFIED BY 'la-nueva';
   FLUSH PRIVILEGES;
   ```
3. Actualiza `DB_PASSWORD` en `01-TOOLS/mysql/.env`.
4. Prueba en un **proceso nuevo**: `php 01-TOOLS/mysql/test_connection.php`. Comprobar la rotación
   dentro del mismo proceso da un falso negativo: `require_once` impide recargar `config/env.php` y
   el proceso sigue usando la contraseña vieja que ya tenía cacheada.
5. No hace falta reiniciar nada: Apache con `mod_php` y PHP-FPM leen la configuración en cada
   petición. Solo tendrías que reiniciar procesos PHP de larga vida (un worker de cola, un daemon).

La contraseña vive también en `01-TOOLS/mysql/.env`, así que no la pegues en este archivo.

## La cuenta `root`: lo que hay medido

Lo que se comprobó el 2026-12-08 en esta máquina:

- `mysql -u root` **sin contraseña** → `Access denied for user 'root'@'localhost' (using password: NO)`.
- `mysql -u root` **con la contraseña de `DB_ROOT_PASSWORD`** → `Access denied … (using password: YES)`.
  Es decir: el valor que guarda el `.env` no abre la cuenta.
- Desde PHP, PDO no puede usarla: el servidor pide **`auth_gssapi_client`**, un método de
  autenticación de Windows que el driver `mysqlnd` no implementa
  (`SQLSTATE[HY000] [2054] The server requested authentication method unknown to the client`).
- El cliente de consola tampoco conecta bajo el sandbox de esta sesión, por un fallo de credenciales
  de Schannel (`SEC_E_NO_CREDENTIALS`), que es del entorno y no de la base.

**Consecuencia:** ninguna herramienta PHP puede usar `root` aquí. Cuando hace falta una cuenta con
poderes —por ejemplo `01-TOOLS/despliegue/build-backup.php`, que crea y borra bases aisladas— se
apunta `DB_ROOT_USER=pepiuox` con **la contraseña de `pepiuox`**, se ejecuta y se devuelve a `root`
al terminar.

Ojo con esto: desde que la aplicación usa `web_editor_app`, **`DB_PASSWORD` ya no es la contraseña de
`pepiuox`**. Si se apunta `DB_ROOT_USER=pepiuox` copiando `DB_PASSWORD` como se hacía antes, el
constructor falla con `Access denied … to database 'pepiuox_build_…'` y deja el paquete sin SQL.
Las dos contraseñas son distintas y viven en sitios distintos.

**Recomendación:** o se le pone a `root` una contraseña fuerte de verdad y se anota en
`DB_ROOT_PASSWORD`, o se asume que `root` solo entra por autenticación de Windows y entonces
`DB_ROOT_PASSWORD` debería desaparecer del `.env` en lugar de quedarse ahí como un valor que no abre
nada y confunde. Una cuenta `root` sin contraseña utilizable por local no es aceptable en un servidor
que no sea de desarrollo.

## Qué cuenta usa cada herramienta

| Herramienta | Cuenta |
|---|---|
| Panel, web pública, copias de seguridad del panel | `DB_USER` (`web_editor_app`) |
| `01-TOOLS/despliegue/build-backup.php` | `DB_ROOT_USER`, que hoy hay que apuntar a `pepiuox` |
| `01-TOOLS/mantenimiento/rotate-passwords.php` | `DB_USER` (escribe contraseñas de usuarios del panel, no de MySQL) |
| `db/migrations/apply.php` | la que se le pase; para migrar, la de administración |
| phpMyAdmin (`C:\ZampGUI\www\pma\config.inc.php`) | `root`, y si se rota hay que tocar también esa línea |

## Deuda conocida

- `pepiuox` conserva `GRANT OPTION` y host `%` (ver arriba).
- `C:\ZampGUI\apache\htdocs\dbtest.php` y `test.php` tienen `root`/`root` escrito y los sirve
  Apache (deuda 13 de la constitución). Siguen ahí.
- `DB_ROOT_PASSWORD` no abre `root` en esta máquina: o se corrige, o se quita.
