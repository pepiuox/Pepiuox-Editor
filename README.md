# PePiuoX Editor

Editor y CMS web en **PHP 8** y **MariaDB** con panel de administración y sitio público:
páginas, versiones, plantillas, menús, usuarios, roles, SEO, archivos, analítica y API.

> **Versión:** 1.1.1 (`config/config.php` → `app_version`) · **Estado:** en desarrollo activo,
> desplegable en un servidor propio con las precauciones de la sección
> [Limitaciones conocidas](#limitaciones-conocidas).
>
> El detalle de cada entrega está en [`CHANGELOG.md`](CHANGELOG.md). Cada publicación del
> código lleva su versión escrita en el archivo `VERSION` del paquete.

---

## Índice

- [Qué es](#qué-es) · [Uso](#uso) · [Funcionalidades](#características-principales)
- [Módulos](#módulos-disponibles) · [Tecnologías](#tecnologías) · [Arquitectura](#arquitectura)
- [Instalación](#instalación) · [Desarrollo](#desarrollo) · [Publicación y actualización](#publicación-de-una-versión)
- [Seguridad](#seguridad) · [Copias de seguridad](#copias-de-seguridad-y-restauración) · [Limitaciones](#limitaciones-conocidas) · [Licencia](#licencia)

## Qué es

PePiuoX Editor es una aplicación web monolítica, sin framework y sin Composer, que permite crear y
mantener un sitio web desde un panel de administración:

- Se escribe el contenido con un **constructor visual** (GrapesJS) y una biblioteca de bloques
  propios basada en Bootstrap 5.
- Cada página guarda **versiones** restaurables.
- La **identidad visual del sitio público** (logotipos, favicon, tema, 16 colores y CSS propio) se
  cambia desde el panel, sin tocar código.
- Usuarios, roles, permisos, 2FA, auditoría y un registro de actividad completan el gobierno del
  sistema.
- Una **API pública versionada** (`/api/v1`) expone páginas y menús a integraciones externas.

## Objetivos

1. Publicar y versionar contenido sin depender de un CMS de terceros ni de un servidor de
   aplicaciones.
2. Mantener una única base de datos MariaDB como fuente de verdad.
3. Poder instalarse en un servidor modesto: PHP + MariaDB + Apache, sin más.

## Características principales

| Área | Qué incluye |
|---|---|
| Contenido | Páginas con constructor visual, bloques reutilizables, plantillas, versiones con restauración, autoguardado, borradores y publicación |
| Navegación | Menús jerárquicos con ítems ordenables, caché de menú y sincronización automática |
| Presentación | **36 temas** listos, 16 colores por tema, 10 huecos de logotipo por contexto, favicon, CSS propio, contraste AA calculado |
| Instalación | Instalador **web** con token de un solo uso y **CLI** interactivo o por opciones; crea/importa la base, el `.env` y el primer Super admin, y registra la versión |
| Actualización | Actualizador versionado con migraciones `.up.sql` pendientes; **solo el rol Super admin** puede ejecutarlo desde el panel o por CLI con identificación de Super admin |
| Identidad y ajustes | Nombre del sitio, descripción, idioma, zona horaria, correo saliente, SEO por defecto |
| Personas | Usuarios, 5 roles, 64 permisos, baneos con caducidad y dispositivos de confianza |
| Seguridad | 2FA (TOTP con códigos de recuperación), CSRF en formularios, limitador de peticiones, historial de accesos fallidos, **permisos por acción en todo el panel** |
| Medición externa | 9 proveedores gratuitos por identificador: GA4, Tag Manager, Yandex Metrica, Clarity, Plausible, Umami y las verificaciones de Google y Bing |
| Consentimiento | Aviso de cookies que **bloquea la medición hasta que el visitante acepta**; los scripts con cookies no se ejecutan antes |
| Observabilidad | Auditoría, registro de actividad, analítica de visitas, estadísticas diarias |
| Operación | Backup lógico de base de datos en `.sql.gz` portable (web y CLI, con retención y SHA-256), copias completas de BD + archivos, restauración, caché de páginas y de aplicación |
| Publicación | Generador del paquete de producción con verificación por reimportación, archivo `VERSION` y registro de cambios dentro |
| Integración | API `/api/v1` con aplicaciones, claves y tokens; internacionalización con traducciones |
| Portada comercial | Página de presentación editable desde el panel, con hero, tarjetas de funciones, especificaciones, beneficios y galería |
| Pie de página | Editor visual del pie: texto de marca, columnas de enlaces, contacto y copyright con marcadores |
| Sitemap | Generado desde el panel y regenerado al guardar páginas o cambiar el menú en uso |

## Módulos disponibles

Cada módulo tiene su ruta en `config/routes.php` y su manual de uso en
[`docs/MANUAL_DE_USUARIO.md`](docs/MANUAL_DE_USUARIO.md).

| Módulo | Ruta base |
|---|---|
| Panel principal | `/admin` |
| Perfil | `/admin/profile` |
| Usuarios · Baneados · Roles | `/admin/users` · `/admin/users/banned` · `/admin/roles` |
| Páginas · Constructor · Versiones | `/admin/pages` · `/admin/pages/{id}/builder` · `/admin/pages/{id}/versions` |
| Plantillas | `/admin/templates` |
| Menús | `/admin/menus` |
| SEO | `/admin/seo` |
| Archivos | `/admin/files` |
| Notificaciones | `/admin/notifications` |
| Caché | `/admin/cache` |
| Configuración e identidad visual | `/admin/settings` |
| Portada comercial | `/admin/settings/landing` · menú lateral **Web pública → Portada** · vista previa en `/admin/settings/landing/preview` |
| Pie de página | `/admin/settings/footer` · menú lateral **Web pública → Pie de página** |
| Sitemap | `/admin/seo/sitemap` |
| Copias de seguridad | `/admin/backups` |
| Actualizaciones (solo Super admin) | `/admin/updates` |
| API | `/admin/api` |
| Traducciones | `/admin/translations` |
| Analítica | `/admin/analytics` · `/admin/analytics/proveedores` |
| Auditoría | `/admin/audit` |
| Seguridad y 2FA | `/admin/security/dashboard` · `/admin/2fa` |
| Sitio público | `/` y `/{slug}` |

## Tecnologías

| Capa | Tecnología real |
|---|---|
| Lenguaje | PHP 8.2+ aceptado por el instalador; **PHP 8.3+ recomendado** (verificado en 8.4.25) · `declare(strict_types=1)` en el código nuevo |
| Base de datos | **MariaDB 11+** (verificado en 12.3.3), PDO con `ERRMODE_EXCEPTION` y `EMULATE_PREPARES => false`. MySQL no es compatible tal cual por las colaciones `utf8mb4_uca1400_ai_ci` |
| Servidor web | Apache 2.4 con `mod_rewrite` (el `.htaccess` de la raíz resuelve todo), o nginx con la reescritura equivalente |
| Dependencias | **Ninguna en tiempo de ejecución**: autoloader PSR-4 propio. No hay Composer |
| Activos front-end | **Servidos desde el propio proyecto, sin CDN**: Bootstrap 5.3.9, Bootstrap Icons 1.13.2, CodeMirror 5.65.21, Chart.js 4.6.2 y fuentes Inter/JetBrains Mono |
| Constructor visual | GrapesJS 0.23.9 con plugins locales (`blocks-basic`, `forms`, `tabs`, `custom-code`, `touch`, `plugin-export`) y biblioteca propia de bloques Bootstrap 5 |
| Interfaz del panel | Bootstrap 5.3.9, GrapesJS 0.23.9, CodeMirror 5.65.21, Chart.js 4.6.2; paneles del builder/plantillas con botones con nombre y cierre/reapertura bajo demanda |
| Tipografías | Inter y JetBrains Mono (locales, subconjuntos latin y latin-ext) |

## Arquitectura

Monolito por capas, sin framework. Una petición recorre siempre el mismo camino:

```
  Navegador
      │
      ▼
  .htaccess (raíz)  ──reescribe──▶  public/index.php      ← front controller REAL
                                          │
                                          ├─ app/bootstrap.php   (inyección de dependencias)
                                          ├─ config/paths.php · config/config.php
                                          ├─ App\Core\Session → App\Core\App::boot()
                                          ├─ App\Core\Router + App\Core\Request
                                          ├─ config/routes.php  (224 rutas, con middleware)
                                          │
                                          ├─ App\Middleware\{Auth,ApiAuth,Permission,RateLimit}
                                          ▼
                                    App\Controller
                                          │
                                          ├─ App\Service   (reglas, transacciones)
                                          ├─ App\Model     (acceso a datos)
                                          └─ App\Core\Database (PDO preparado)
                                          │
                                          ▼
                                     views/… (HTML)
```

> El `index.php` de la raíz existe y arranca la aplicación, pero bajo el `.htaccess` de la raíz
> **no se ejecuta**: todo se reescribe hacia `public/`. Es código muerto por HTTP.

Capas fijas, por convención del proyecto:

| Carpeta | Responsabilidad |
|---|---|
| `app/Controllers` | Reciben la petición, validan, delegan y eligen la vista |
| `app/Services` | Reglas de negocio, transacciones, integraciones |
| `app/Models` | Consultas y persistencia |
| `app/Core` | Router, Request, Response, Session, Auth, CSRF, Validator, View, Database |
| `app/Middleware` | Autenticación, autorización, límite de peticiones |
| `app/Helpers` | Funciones globales (`e()`, `url()`, `asset()`, …) |

## Estructura de directorios

```
PePiuoX-Editor/
├── index.php                 Front controller de la raíz (no recibe tráfico bajo el .htaccess)
├── .htaccess                 Reescribe todo hacia public/ y emite cabeceras de seguridad
├── install.php               Asistente web de instalación (token, anti-abuso y autodesactivación)
├── README.md                 Este documento
├── CHANGELOG.md              Qué cambió en cada versión
├── bin/                      Entradas CLI: install.php · update.php · db-backup.php
├── public/                   Document root recomendado
│   ├── index.php             Front controller real
│   ├── install.php           Acceso a /install.php cuando el document root es public/
│   ├── page.php · uploads.php · sitemap.xml
│   └── assets/{css,js,js/blocks,vendor}   Activos locales (sin CDN)
├── app/
│   ├── Controllers/          Incluye UpdatesController (solo Super admin)
│   ├── Services/             InstallerService · SqlScriptService · UpdateService · DatabaseBackupService · BackupService
│   └── …
├── config/                   config.php · database.php · env.php · paths.php · routes.php · permissions.php · services.php
├── views/                    Plantillas por módulo + layouts/ + partials/ + public/ + updates/
├── db/
│   ├── db-full.sql           Esquema de referencia (incluye rutinas, vistas y triggers)
│   ├── migrations/           Migraciones up/down + apply.php
│   ├── install/
│   │   └── initial_database.sql   Instalación limpia: estructura + catálogos (sin datos de nadie)
│   └── backup/
│       └── database_backup_YYYYMMDD.sql
├── 01-TOOLS/                 Fuera de la raíz web — ver 01-TOOLS/*/README.md
│   ├── bootstrap/            create-admin.php (primer Super Admin) · seed-pages.php (páginas base)
│   ├── despliegue/           build-backup.php: genera y verifica el paquete de producción · verificar.php
│   ├── mysql/                .env (ignorado por git) · .env.example · test_connection.php
│   ├── mantenimiento/        sanitize-dump.php · rotate-api-tokens.php · rotate-passwords.php
│   └── diagnostics/          Scripts retirados; se conservan por historial
├── docs/                     Manuales, rutas, estructura y tema público
├── 02-DOCS/wiki/             Memoria del proyecto: constitución, decisiones y ficha por cambio
├── storage/                  cache/ · logs/ · backups/ · versions/ · .installed  (escribible)
├── uploads/                  Medios subidos (escribible)
├── release/                  Paquete de producción para pruebas (generado; no versionar)
└── tests/                    blocks-library · builder · paneles · public-theme · seguridad · instalación · backup
```

## Requisitos técnicos

### Entorno mínimo para desplegar

| Requisito | Detalle |
|---|---|
| **PHP** | **8.2+** aceptado por el instalador; **8.3+ recomendado** (verificado en 8.4.25). Extensiones obligatorias para instalar: `pdo_mysql`, `mbstring`, `json`, `openssl`, `fileinfo`, `gd`, `curl`, `zip`. `intl` es recomendable según el manual de instalación |
| **Base de datos** | **MariaDB 11+** (verificado en 12.3.3). El esquema usa colaciones `utf8mb4_uca1400_ai_ci` propias de MariaDB: **MySQL no sirve tal cual** |
| **Servidor web** | Apache 2.4 con `mod_rewrite` y `.htaccess`, o nginx con reescritura equivalente al front controller |
| **Document root** | Debe apuntar a **`public/`**, nunca a la raíz del proyecto. `/install.php` funciona también con document root en `public/` |
| **HTTPS** | Recomendado y necesario para cookies `Secure`. El `.env` generado por el instalador pone `SESSION_SECURE=true` cuando la URL pública es `https://` |
| **Escritura PHP** | `storage/` (y `storage/backups`, `storage/cache`, `storage/logs`, `storage/versions`), `uploads/` y `01-TOOLS/mysql/` para escribir el `.env` |
| **Extensiones de backup** | `zlib` para `.sql.gz`; `ZipArchive` (extensión `zip`) para copias de archivos/completas en ZIP |
| **Tareas programadas** | `CRON_TOKEN` en el entorno o `.env`; sin él los endpoints `/cron/*` responden 401 |
| **Espacio en disco** | Suficiente para `storage/backups/` y `uploads/`; los backups no se guardan en la base ni en el document root |

### Cuentas MySQL y privilegios

- **Cuenta de la aplicación (`DB_USER`)**: solo `SELECT, INSERT, UPDATE, DELETE` sobre la base de la plataforma. Es la que usa el sitio y la que hace los backups de datos.
- **Cuenta de instalación/actualización de esquema**: se usa solo durante la instalación o cuando hay migraciones pendientes. Necesita permisos de `CREATE`, `ALTER`, `DROP`, `INDEX`, `REFERENCES`, `CREATE VIEW`, `SHOW VIEW`, `TRIGGER`, `CREATE ROUTINE` y `ALTER ROUTINE` según los objetos del volcado. En `.env` puede configurarse como `DB_ROOT_USER` / `DB_ROOT_PASSWORD` (o `DB_ADMIN_USER` / `DB_ADMIN_PASSWORD`) y no se usa en peticiones normales.
- La cuenta de la aplicación con permisos mínimos **no puede leer vistas/triggers/rutinas** con `SHOW CREATE`; el backup de base de datos lo advierte y continúa con tablas y datos. Para copiar también esos objetos, usar una cuenta con `SHOW VIEW`, `TRIGGER` y `SHOW_ROUTINE` o `mysqldump`.

## Instalación

Hay tres caminos; los dos primeros usan el mismo núcleo (`InstallerService`) y el esquema limpio `db/install/initial_database.sql` (53 tablas, 2 vistas, 4 triggers, 5 rutinas; sin datos de personas).

### A. Instalación por consola (recomendada)

```bash
# Ver requisitos y estado
php bin/install.php --status

# Instalación interactiva (pregunta los datos que falten)
php bin/install.php

# O completamente por opciones, útil en automatización
php bin/install.php \
  --db-host=127.0.0.1 --db-port=3306 --db-name=mi_base --db-user=mi_usuario \
  --site-url=https://mi-dominio.com \
  --admin-user=admin --admin-email=admin@mi-dominio.com \
  --yes
```

- `--db-pass` y `--admin-pass` se aceptan, pero es preferible usar las variables de entorno `DB_PASSWORD` e `INSTALL_ADMIN_PASSWORD` o la pregunta interactiva (contraseña oculta en Unix).
- Comprueba requisitos, crea la base si no existe, importa el esquema cuando está vacía, crea el primer Super admin (contraseña mínima 12, `password_hash` coste 12), escribe `01-TOOLS/mysql/.env` con permisos 0600 y genera `APP_KEY`/`CRON_TOKEN` si faltan.
- Registra la versión instalada y las migraciones ya incluidas en el esquema, y escribe `storage/.installed`.
- Si la base ya tiene tablas de la plataforma, **no las borra**; si ya hay un Super admin, no crea ni modifica cuentas.
- Requiere que el paquete incluya el SQL (`db/install/initial_database.sql`). Un paquete generado con `--sin-db` no sirve para una base vacía.

### B. Instalación web

```bash
# En el servidor, una vez
php install.php --make-token
# Si el navegador no entra desde localhost del servidor:
php install.php --allow-remote
```

Abre `https://tu-dominio/install.php`, pega el token y completa base de datos, URL pública y datos del Super admin. El asistente:

- Exige un **token de un solo uso** de 48 caracteres hexadecimales, válido una hora, con máximo 20 intentos fallidos.
- Solo acepta peticiones locales salvo `--allow-remote` (archivo temporal) o `INSTALL_ALLOW_REMOTE=1`.
- En hostings sin terminal puede habilitarse con las variables de entorno `INSTALL_TOKEN` e `INSTALL_ALLOW_REMOTE=1`.
- Al terminar escribe `storage/.installed`, borra el token y responde `410 Gone` para siempre. Puedes borrar `install.php` después.

### C. Instalación manual (alternativa)

```powershell
Copy-Item 01-TOOLS\mysql\.env.example 01-TOOLS\mysql\.env
# edita DB_NAME, DB_USER, DB_PASSWORD y APP_URL
mysql -u <admin> -p < db\install\initial_database.sql
php 01-TOOLS\bootstrap\create-admin.php --username=admin --email=tu@dominio.com --generate
php 01-TOOLS\mysql\test_connection.php
php -S 127.0.0.1:8000 -t public
```

### Después de instalar

1. Entra en `/login` con el Super admin creado y cambia la contraseña; activa 2FA en `/admin/2fa`.
2. Revisa `APP_URL`, `APP_DEBUG=false`, `SESSION_SECURE` y `CRON_TOKEN` en `01-TOOLS/mysql/.env` (el instalador ya deja valores correctos; en el paquete pueden ajustarse al dominio real).
3. Configura las tareas cron con el token; sin él los endpoints `/cron/*` rechazan la petición.
4. Comprueba la instalación con `php 01-TOOLS/despliegue/verificar.php` desde la raíz del paquete o `php tests/seguridad/check.php` en desarrollo.
5. Programa el primer backup de base de datos: `/admin/backups` o `php bin/db-backup.php`.

La guía completa —servidor web, privilegios mínimos, SSL, tareas programadas, restauración y solución de errores— está en [`docs/MANUAL_DE_INSTALACION.md`](docs/MANUAL_DE_INSTALACION.md); la guía breve actualizada está en [`docs/INSTALL.md`](docs/INSTALL.md).

## Configuración inicial

| Qué | Dónde |
|---|---|
| Credenciales de base de datos | `01-TOOLS/mysql/.env` (ignorado por git) o variables de entorno del proceso |
| Credenciales de esquema para instalar/actualizar | `DB_ROOT_USER` / `DB_ROOT_PASSWORD` o `DB_ADMIN_USER` / `DB_ADMIN_PASSWORD`; solo se usan en instalación/migraciones, nunca en el tráfico normal |
| Token de las tareas programadas | `01-TOOLS/mysql/.env` → `CRON_TOKEN`. **Sin él, todos los `/cron/*` responden 401** |
| Clave de cifrado y firma | `APP_KEY`, 64 caracteres hexadecimales; el instalador la genera si falta. No cambiarla sin plan de rotación |
| URL pública y cookies | `APP_URL` (sin barra final), `SESSION_SECURE=true|false`, `APP_DEBUG=false` en producción |
| Marca de instalación | `storage/.installed` (la escribe el instalador; desactiva el asistente web) |
| Versión y migraciones registradas | Tabla `settings`, grupo `system`: `installed_version`, `applied_migrations`, `installed_at`, `updated_at` |
| Nombre del sitio, descripción, idioma, zona horaria | `Configuración → General`, o `config/config.php` como valor por defecto |
| Identidad visual del sitio público | `Configuración → Identidad visual / Logotipos / Favicon / Temas / Colores / CSS` |
| Depuración y URL base | `config/config.php` → `debug`, `app_url` |
| Sesiones (Secure cuando haya HTTPS) | `config/config.php` → `session` |

## Acceso al sistema

- Sitio público: `/`
- Inicio de sesión: `/login`
- Panel: `/admin`

## Uso

El recorrido habitual, de cero a un sitio publicado.

### 1. Primer acceso

Entra en `/login` con el superadministrador que creaste al instalar y **cambia la contraseña**
en `Perfil → Contraseña`. Después activa el segundo factor en `/admin/2fa`: te da un código QR y
**diez códigos de recuperación** que puedes descargar o copiar. Guárdalos fuera del servidor: si
pierdes el móvil y los códigos, no hay forma de entrar.

### 2. Contenido

| Paso | Dónde |
|---|---|
| Crear la página | `/admin/pages` → **Nueva página** |
| Escribir el contenido | Constructor visual: arrastras bloques de Bootstrap 5 y editas en el sitio |
| Guardar sin publicar | Queda como borrador; puedes verla en vista previa |
| Publicar | Cambia el estado y la página aparece en `/{slug}` |
| Volver atrás | `/admin/pages/{id}/versions`: cada guardado deja una versión restaurable |
| Reutilizar estructura | `/admin/templates`: guardas una página como plantilla y la usas de base |

El código (`<script>`) dentro del contenido se guarda tal cual y se publica sin filtrar: **la
confianza en quien edita es total**. Si el panel va a tener más de un editor, eso hay que cambiarlo
antes.

### 3. Navegación

`/admin/menus` monta el árbol de navegación. Los ítems se ordenan arrastrando. El menú marcado
como *en uso* es el que pinta el sitio público, y al cambiarlo se regenera el sitemap.

### 4. Identidad visual

`/admin/settings` agrupa las pestañas en dos bloques: **Sistema** (General, SEO, Cache, Correo) y **Web pública** (Identidad visual, Logotipos e iconos, Favicon, Temas, Colores, CSS personalizado, Vista previa). La navegación se reparte en cuadrícula adaptable y se recorre con teclado (flechas, Inicio, Fin).

- **General**: nombre, descripción, idioma y zona horaria.
- **Temas**: 36 paletas listas. Al aplicar una se cargan sus 16 colores y los textos sobre
  superficies vuelven a «automático». Puedes partir de un tema y ajustar después color a color.
- **Colores**: los 16 colores con su contraste calculado. El panel **avisa si un par baja de
  4,5:1**, que es el mínimo AA que exige el proyecto.
- **Logotipos y favicon**: diez huecos por contexto (cabecera, pie, correo, redes…).
- **CSS personalizado**: se carga en la web pública y en el lienzo de GrapesJS (que replica la web pública). Las reglas se acotan bajo `body.public-site`; `:root { --mi-color: … }` se aplica al propio `body.public-site`, por lo que las variables funcionan también dentro del canvas.

### 5. Medición

`/admin/analytics/proveedores`. Se configura con el **identificador** de cada proveedor, nunca
pegando su código:

| Proveedor | Qué se pega |
|---|---|
| Google Analytics 4 | `G-XXXXXXXXXX` |
| Google Tag Manager | `GTM-XXXXXXX` |
| Yandex Metrica | el número de contador |
| Microsoft Clarity | el identificador del proyecto |
| Plausible · Umami | el dominio · el identificador y la URL del servidor |
| Search Console · Bing | la cadena de verificación de propiedad |

Un valor con el formato equivocado **se descarta al guardar** y el panel lo dice; en la lista
aparece marcado como *descartado* en vez de publicarse. Un identificador mal escrito no puede
romper la página ni colar código en ella.

Si activas Tag Manager, configura GA4 **dentro de GTM** y deja vacío el campo de Analytics: si no,
se cargaría dos veces.

### 6. Consentimiento de cookies

No hay nada que activar: **el aviso aparece solo** cuando hay algún proveedor configurado que
instale cookies (GA4, GTM, Yandex, Clarity). Hasta que el visitante acepta, esos scripts llegan
al navegador en cuarentena y **no se ejecutan**. Plausible y Umami no usan cookies, así que se
emiten siempre y no disparan el aviso.

La decisión se guarda un año. El enlace a la política de cookies se configura en la misma pantalla;
si lo dejas vacío, el aviso sale sin enlace. **El aviso cubre el consentimiento, no el contenido
legal**: el texto de la política es responsabilidad del titular.

### 7. Personas y permisos

`/admin/users` para las cuentas, `/admin/roles` para roles y sus permisos, y
`/admin/users/banned` para los baneos con caducidad. Una cuenta nueva no puede hacer nada hasta
que su rol tenga permisos.

### 8. Mantenimiento

| Tarea | Dónde |
|---|---|
| Copia de seguridad | `/admin/backups` (opción «Solo BD» = `.sql.gz` portable) o `php bin/db-backup.php`; copia completa con `type=full` |
| Actualizar la plataforma | Tras desplegar código nuevo: `/admin/updates` (solo Super admin) o `php bin/update.php --super-admin=… --yes` |
| Vaciar caché | `/admin/cache` tras cambiar plantillas, menús o ajustes |
| Ver qué pasó | `/admin/audit` para auditoría, `/admin/analytics` para visitas propias |
| Revisar el sitemap | `/admin/seo/sitemap` |

---

## Desarrollo

Cómo se trabaja en este repositorio.

### Entorno local

```powershell
php -S 127.0.0.1:8000 -t public      # sirve el sitio
php 01-TOOLS\mysql\test_connection.php   # comprueba la conexión a MariaDB
```

No hay Composer ni `node_modules` obligatorio: el autoloader PSR-4 es propio
(`app/` → `App\`). Las baterías de `tests/` son scripts PHP sueltos, no PHPUnit.

### Dónde va cada cosa

Antes de escribir, decide en qué capa cae:

| Si tu código… | Va en |
|---|---|
| Lee la petición, valida y elige la vista | `app/Controllers` |
| Aplica reglas de negocio, transacciones, integraciones | `app/Services` |
| Consulta o escribe la base | `app/Models` |
| Es infraestructura reutilizable | `app/Core` |
| Corre antes del controlador | `app/Middleware` |
| Es una función global de plantilla | `app/Helpers` |

Un controlador **no** hace SQL: delega en el modelo. Un modelo **no** decide permisos: eso es del
middleware y del mapa de `config/permissions.php`.

### Añadir una pantalla

1. **Ruta** en `config/routes.php`, con su middleware (`$auth` para el panel).
2. **Permiso** en `config/permissions.php` para esa acción concreta. El mapa es la autoridad:
   `tests/seguridad/check.php` **falla si aparece una acción sin clasificar**, así que no se puede
   olvidar.
3. **Método** en el controlador: valida, delega, elige la vista.
4. **Vista** en `views/`, y la lógica de datos en el servicio o modelo.
5. **Comprobación real**: pinta la vista y mira el HTML. Ver más abajo.

### Convenciones que no se negocian

- `declare(strict_types=1);` en todo archivo nuevo.
- **PDO preparado siempre**. Cero concatenación de entrada en SQL.
- **Escapar al imprimir** con `e()`, y con `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` cuando no
  haya helper a mano.
- **En las vistas, las clases del núcleo van con espacio de nombres completo**:
  `\App\Core\CSRF::field()`, no `CSRF::field()`. Las vistas no declaran `namespace`, así que el
  nombre corto se resuelve en el espacio global y PHP falla con `Class "CSRF" not found`. Este
  fallo se coló en ocho vistas y se corrigió en la 1.1.0.
- **CSRF en todo formulario que cambia estado**.
- Contraseñas con `password_hash()`; nunca `md5` ni `sha1`.
- El HTML que viaja a la base no se confía: se escapa al pintarlo.

### Añadir un tema

Los temas viven en `app/Services/PublicThemeService.php`, constante `THEME_PRESETS`. Cada uno es:

```php
'mi-tema' => [
    'label'       => 'Mi tema',
    'description' => 'Una frase que lo describa.',
    'colors'      => [
        'color_primary'    => '#1f6feb',
        // … hasta 16 claves, las mismas en todos los temas
    ],
],
```

Reglas: **las 16 claves exactas** (el servicio las compara con `COLOR_LABELS`), HEX de seis
dígitos, y **contraste AA 4,5:1** entre texto y fondo. Un tema que no cumpla se ve mal y rompe la
constitución del proyecto, así que antes de darlo por bueno mide los pares de contraste.

### Cómo se comprueba

No hay CI. La comprobación es disciplina y se hace así:

```powershell
# 1. Sintaxis de todo el proyecto
Get-ChildItem app,views,config,01-TOOLS -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }

# 2. Baterías del proyecto
php tests\seguridad\check.php
php tests\rutas\check.php
```

Y para lo que las baterías no cubren, **se pinta la vista y se mira el HTML**: se incluye el archivo
en un script con los datos que espera y se comprueba que no lanza excepción y que contiene lo que
debe. Para lo que toca base de datos, se importa `db/install/initial_database.sql` en una base de
usos múltiples, se ejecuta el cambio y **se borra la base al terminar**. Nunca sobre una base con
datos que importen.

> **Un error de sintaxis no es un error lógico.** Que `php -l` pase solo significa que el archivo se
> puede leer. La 1.1.0 arregló cinco fallos que llevaban tiempo ahí y todos pasaban el análisis de
> sintaxis.

### Git

Mensajes en **Conventional Commits con gitmoji**, en español:

```
🐛 fix(2fa): activar deja de fallar por una transacción anidada
✨ feat(analytics): view de proveedores de medición externa
📄 docs(licencias): corrige el nombre del titular en la LAMC
```

Un commit, un motivo. Si el mensaje necesita un «y», probablemente son dos.

## Publicación de una versión

Cada entrega es un paquete de producción versionado. El generador escribe por defecto en `backup/`; `--destino=release` lo deja en `release/`, que está en `.gitignore` por contener el `.env` generado y no debe versionarse.

```powershell
# 1. Sube la versión en config/config.php → app_version
# 2. Confirma ese cambio  ← hazlo ANTES de compilar
# 3. Si hay cambios de esquema, añade db/migrations/AAAA_MM_DD_descripcion.up.sql (y su .down.sql)
# 4. Anota el cambio en CHANGELOG.md
# 5. Confirmar en Git
# 6. Generar el paquete completo (código + SQL limpio verificado)
php 01-TOOLS\despliegue\build-backup.php --yes --desde-base=<base> --destino=release
```

El generador **verifica lo que produce**: importa el SQL en una base aislada y comprueba que salen
las tablas, páginas y menús esperados; si no cuadra, falla en lugar de dejar un paquete roto.
La lista blanca incluye `app`, `config`, `views`, `public`, `db/migrations`, `docs`, `01-TOOLS` de producción y `bin/` (instalador, actualizador y backup CLI). Quedan fuera `tests`, `02-DOCS`, `.git`, `private`, `backup/`, `release/` y cualquier `.env` local.

Qué deja en el paquete:

| Archivo | Qué contiene |
|---|---|
| `VERSION` | Versión, fecha de compilación, commit, origen de datos y contenido |
| `INSTALAR.md` | Pasos de instalación y la contraseña temporal del superadmin |
| `CHANGELOG.md` | El registro de cambios de esa publicación |
| `db/install/initial_database.sql` | Estructura y catálogos, sin `DEFINER` |

Opciones: `--desde-base=<base>` se lleva el sitio ya montado, `--destino=<carpeta>` cambia el
destino, `--sin-db` omite la base y `--dry-run` no escribe nada. **Un paquete `--sin-db` no incluye `db/install/initial_database.sql` y no puede instalar una base vacía**; sirve para copiar solo archivos.

**El orden importa**: confirmar la subida de versión y compilar después. Si compilas antes, el
`VERSION` apunta a un commit que todavía no dice esa versión.

**La contraseña del superadmin cambia en cada compilación.** Anótala antes de cada prueba y no
vuelvas a compilar con un paquete que ya estés usando.

### Actualización de una instalación ya desplegada

El actualizador **no descarga código**: primero se despliega el paquete nuevo (o se sustituyen los archivos de la nueva versión) y después se actualiza la base y el registro de versión.

1. **Backup previo obligatorio de la base**: `php bin/db-backup.php` o `/admin/backups` → «Solo BD».
2. Subir el código nuevo respetando `01-TOOLS/mysql/.env` y `uploads/` del servidor.
3. Ejecutar la actualización:

```bash
# Panel: iniciar sesión como Super admin → Administración → Actualizaciones
# o por consola (exige identificar a un Super admin activo):
php bin/update.php --status
php bin/update.php --super-admin=admin --dry-run
php bin/update.php --super-admin=admin --yes
```

- **Solo el rol Super admin** puede actualizar. La web lo comprueba en sesión, en el rol real de la base y en el mapa de permisos (`updates.manage`); la CLI exige `--super-admin=USUARIO_O_CORREO` de un Super admin activo.
- Se aplican en orden las migraciones `db/migrations/*.up.sql` cuyo id no esté en `settings.system.applied_migrations`. Cada migración se registra al terminar; si una falla, no se registra ni avanza la versión.
- Las migraciones de esquema necesitan una cuenta MySQL con permisos suficientes: el formulario web permite introducirla solo para esa petición (no se guarda ni se registra) o se usan `DB_ROOT_*` / `DB_ADMIN_*` del entorno.
- `--adopt` registra la versión actual como línea base sin ejecutar SQL, útil en bases anteriores al actualizador. `--dry-run` no escribe. No se ejecutan `.down.sql` ni versiones hacia atrás.
- Tras actualizar, comprobar el estado en `/admin/updates` (debe quedar «al día») y revisar `audit_logs`.

---

## Seguridad

Implementado y comprobable en el código:

- Consultas con **PDO preparado** en toda la capa de datos.
- **Permisos por acción en todo el panel.** Un mapa único (`config/permissions.php`) asocia cada acción a su permiso y el router lo aplica antes de ejecutar el controlador: 184 de 220 acciones están protegidas y las 36 restantes están justificadas (rutas públicas, pantallas propias, cron por token). `tests/seguridad/check.php` falla si aparece una acción nueva sin clasificar.
- **CSRF** en los formularios que cambian estado (97 formularios, 135 comprobaciones en controladores).
- Contraseñas con `password_hash()` (`PASSWORD_DEFAULT`, coste **12**); nunca MD5 ni SHA1.
- Sesiones con `httponly` y `samesite`; `secure` se activa al servir por HTTPS.
- `AuthMiddleware` en todo `/admin/*`, `ApiAuthMiddleware` en `/api/v1/*`, limitador de peticiones en login, registro, recuperación y 2FA.
- **El limitador falla en cerrado**: si no se puede construir, las rutas sensibles responden 503 en lugar de aceptar intentos sin contar.
- **Tareas programadas por token**: `CRON_TOKEN` en el entorno, comparado con `hash_equals`. Sin token configurado, todos los `/cron/*` rechazan la petición.
- Cabeceras de seguridad emitidas por `App\Core\SecurityHeaders`: `Content-Security-Policy` con nonces por petición, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy` y `Strict-Transport-Security` cuando la petición es HTTPS.
- Todos los activos estáticos (Bootstrap, iconos, fuentes, CodeMirror, GrapesJS, Chart.js) se sirven desde el propio proyecto: no hay CDN de assets ni peticiones a terceros para arrancar el panel o el builder.
- Credenciales fuera del repositorio; la aplicación usa una cuenta de base de datos con solo
  `SELECT, INSERT, UPDATE, DELETE`.
- **Los identificadores de medición se validan contra un patrón** antes de publicarse y se escapan
  al imprimirse. Un valor con comillas o etiquetas no se guarda: se descarta con aviso. Es lo que
  impide que la pantalla de proveedores sirva para inyectar código en todas las páginas.
- **La medición con cookies no arranca sin consentimiento.** Los scripts salen como
  `type="text/plain"` y el navegador no los ejecuta hasta que el visitante acepta.
- La pantalla de proveedores exige el permiso `settings.manage`: configurar la medición es
  configuración del sitio, no una consulta de métricas.

**Nota:** la CSP permite únicamente los proveedores de medición que el administrador configure de forma explícita; el resto de scripts propios van con nonce. Los secretos históricos del repositorio siguen requiriendo rotación si alguna vez se expusieron (ver [Limitaciones conocidas](#limitaciones-conocidas)).

## Copias de seguridad y restauración

### Backup de base de datos integrado

- **Panel:** `/admin/backups` → tipo **«Solo BD»** (volcado SQL `.sql.gz` portable) o **«Completo»** (BD + archivos en ZIP).
- **CLI:**

```bash
php bin/db-backup.php
php bin/db-backup.php --output=C:\copias --keep=14
php bin/db-backup.php --json
```

- El servicio (`DatabaseBackupService`) lee con PDO dentro de una transacción, escribe de forma atómica (`.tmp` → renombrado), comprime con gzip y devuelve tamaño, SHA-256, tablas, filas y avisos.
- Incluye tablas base y datos; intenta además vistas, triggers, funciones y procedimientos, pero **si la cuenta MySQL no tiene privilegios para leerlos, los omite con aviso**. La cuenta mínima de la aplicación solo tiene DML, por lo que en ese caso el volcado es de tablas y datos.
- Los archivos se guardan en `storage/backups/` (fuera del document root). `--keep=N` rota los `db_*.sql.gz` del directorio de salida.
- La restauración desde el panel usa `SqlScriptService`, que entiende `DELIMITER ;;` y cuerpos de triggers/rutinas.

### Backup completo con `mysqldump` (alternativa)

```powershell
# Respaldo completo, con vistas, rutinas y triggers
# --skip-ssl es obligatorio en Windows con MariaDB: sin él, mysqldump falla
mysqldump --user=<admin> --password --host=127.0.0.1 --port=3306 --skip-ssl `
  --single-transaction --skip-lock-tables --routines --triggers --events `
  --default-character-set=utf8mb4 --hex-blob --complete-insert `
  --result-file=db/backup/database_backup_$(Get-Date -f yyyyMMdd).sql web_editor_db

# Restauración en una base NUEVA (nunca sobre la de producción sin querer)
mysql -u <admin> -p -e "CREATE DATABASE restauracion CHARACTER SET utf8mb4 COLLATE utf8mb4_uca1400_ai_ci"
mysql -u <admin> -p restauracion < db/backup/database_backup_20261031.sql
```

`db/install/initial_database.sql` **no es un respaldo**: instala limpio. `db/backup/` guarda copias fieles. El detalle —incluido el aviso sobre `DEFINER=root@localhost` conservado en el volcado— está en el manual de instalación. Ficha del módulo: [`02-DOCS/wiki/ftd/backup-base-de-datos.md`](02-DOCS/wiki/ftd/backup-base-de-datos.md).

## Documentación relacionada

| Documento | Qué es |
|---|---|
| [`CHANGELOG.md`](CHANGELOG.md) | Qué cambió en cada versión y qué queda pendiente |
| [`docs/MANUAL_DE_INSTALACION.md`](docs/MANUAL_DE_INSTALACION.md) | Instalación, despliegue, respaldo y restauración |
| [`docs/MANUAL_DE_USUARIO.md`](docs/MANUAL_DE_USUARIO.md) | Uso del panel, módulo a módulo, con procedimientos |
| [`docs/ESPECIFICACIONES_TECNICAS.md`](docs/ESPECIFICACIONES_TECNICAS.md) | Arquitectura, modelo de datos, contratos, deuda y riesgos |
| [`docs/INFORME_DE_VALIDACION.md`](docs/INFORME_DE_VALIDACION.md) | Qué se ejecutó, qué salió y qué no se pudo comprobar |
| [`02-DOCS/wiki/sdd/constitution.md`](02-DOCS/wiki/sdd/constitution.md) | Las 26 reglas no negociables del proyecto |
| [`02-DOCS/wiki/index.md`](02-DOCS/wiki/index.md) | La memoria del proyecto: por dónde empezar a leerla |
| [`02-DOCS/wiki/ftd/inventario-tecnico-plataforma.md`](02-DOCS/wiki/ftd/inventario-tecnico-plataforma.md) | Inventario verificado de módulos, contenido editable y residuos |
| [`docs/ROUTES.md`](docs/ROUTES.md) | Rutas de la aplicación |
| [`docs/PUBLIC_THEME.md`](docs/PUBLIC_THEME.md) | Personalización visual del sitio público |
| [`docs/BLOCK_LIBRARY.md`](docs/BLOCK_LIBRARY.md) | Biblioteca de bloques del constructor |
| [`docs/INSTALL.md`](docs/INSTALL.md) | Guía breve de instalación y endurecimiento |
| [`02-DOCS/wiki/ftd/instalador-web-cli-y-actualizador.md`](02-DOCS/wiki/ftd/instalador-web-cli-y-actualizador.md) | Diseño, seguridad y evidencias del instalador web/CLI y del actualizador |
| [`02-DOCS/wiki/ftd/backup-base-de-datos.md`](02-DOCS/wiki/ftd/backup-base-de-datos.md) | Módulo de backup lógico de base de datos, CLI, retención y limitaciones |
| [`02-DOCS/wiki/ftd/editor-grapesjs-paneles-visibles.md`](02-DOCS/wiki/ftd/editor-grapesjs-paneles-visibles.md) | Editor GrapesJS: paneles visibles, ancho de trabajo y campos completos |
| [`docs/LICENCIA DE USO LIBRE Y ATRIBUCIÓN (LULA) v1.0.md`](docs/LICENCIA%20DE%20USO%20LIBRE%20Y%20ATRIBUCI%C3%93N%20%28LULA%29%20v1.0.md) | Licencia de uso y atribución |
| [`docs/LAMC PEPIUOX v1.0.md`](docs/LAMC%20PEPIUOX%20v1.0.md) | Licencia de atribución, mejora continua y responsabilidad |

## Limitaciones conocidas

Se declaran en voz alta porque afectan a cómo se opera la plataforma, no porque estén resueltas:

1. **CSP y HSTS activos**, activos estáticos servidos en local y sin CDN de assets. La CSP solo abre los proveedores de medición que el administrador configure; el HTML de página se inyecta prácticamente en crudo en el sitio público, así que la confianza en quien edita sigue siendo total.
2. **Ningún fallo funcional conocido de rutas.** Las que fallaban por desajuste archivo↔clase
   (`/admin/components*`, `/lang/{code}`, `/page*`) y la pantalla de actividad de auditoría, que quedaba
   tapada por `/admin/audit/{id}`, **ya funcionan** y están cubiertas por `tests/rutas/check.php`.
3. **No hay CI ni PHPUnit.** Lo automatizado son las baterías del propio proyecto: `tests/builder`, `tests/paneles`, `tests/backup`, `tests/instalacion`, `tests/landing`, `tests/sitemap`, `tests/seguridad` y `tests/blocks-library`, entre otras.
4. **Residuos:** 10 controladores sin uso y ~590 KB de modelos y servicios duplicados.
5. `pages.startpage` no tiene unicidad garantizada: guardar una nueva portada no desmarca la anterior.
6. **El historial de git conserva secretos antiguos.** Los volcados versionados ya no llevan hashes ni
   filas de aplicaciones de API, y los tokens filtrados se rotaron en la base. Pero los commits
   anteriores siguen conteniéndolos: borrarlos del historial exige reescribirlo. Los **respaldos**
   (db/backup/) ya no se versionan.
7. **El cron necesita `CRON_TOKEN`.** Sin ese valor los seis endpoints responden 401 a propósito.

Resueltas el 2026-10-31 y verificadas: ① el middleware de permisos ya está en vigor en todo el panel
(deuda 14), ② el token del cron es estable y `/cron/process-expired-bans` exige credencial (deuda 15),
③ `VersionsController` comprueba permisos y el limitador falla en cerrado, ④ las tres rutas que daban 500 por desajuste archivo↔clase y la pantalla de actividad de auditoría funcionan (deudas 17 y 18), ⑤ los volcados versionados ya no llevan hashes ni secretos de API y los tokens filtrados están rotados (deudas 7 y 16). El detalle está en
[`02-DOCS/wiki/sdd/constitution.md`](02-DOCS/wiki/sdd/constitution.md).

## Versiones e historial de cambios

| Fecha | Versión | Cambio |
|---|---|---|
| Sin publicar | 1.1.1 | Instalador web/CLI, actualizador versionado solo para Super admin, backup lógico de base de datos en `.sql.gz` con CLI, pestañas de Configuración agrupadas, CSS personalizado con `:root` en web/canvas, paneles del editor bajo demanda y GrapesJS 0.23.9 con activos locales |
| 2026-11-03 | 1.1.1 | El paquete de producción viaja con su registro de cambios dentro |
| 2026-11-03 | 1.1.0 | 36 temas (25 paletas de Bootswatch ajustadas a AA) · proveedores de medición externa · aviso de cookies con bloqueo real · generador del paquete con verificación y versionado · 2FA, CSRF y enlaces de notificación corregidos |
| 2026-10-31 | — | Paquete de instalación (`db/install/initial_database.sql`), respaldo verificado por restauración y `01-TOOLS/bootstrap/create-admin.php` |
| 2026-10-31 | — | Inventario técnico verificado de la plataforma |
| 2026-10-17 | 1.0.0 | Constitución ratificada; credenciales fuera de git; scripts de diagnóstico fuera de la raíz web; guía de instalación reescrita |
| anterior | — | Constructor visual de bloques Bootstrap 5, personalización visual del sitio público, sistema de menús |

El historial completo y las decisiones están en [`02-DOCS/wiki/`](02-DOCS/wiki/index.md).

## Licencia

El proyecto se publica bajo **dos textos propios**, ambos en `docs/`:

| Documento | Qué regula |
|---|---|
| [Licencia de Uso Libre y Atribución (LULA) v1.0](docs/LICENCIA%20DE%20USO%20LIBRE%20Y%20ATRIBUCI%C3%93N%20%28LULA%29%20v1.0.md) | Uso, copia, modificación y distribución, con la atribución que exige |
| [Licencia de Atribución, Mejora Continua y Exención de Responsabilidad (LAMC) PePiuoX v1.0](docs/LAMC%20PEPIUOX%20v1.0.md) | Atribución, aportación de mejoras y límites de responsabilidad |

Ambas exigen **atribución al titular**: `Jose Ricardo Mantilla Mantilla (PePiuoX)`.

Si vas a redistribuir el código o publicar una versión modificada, lee los dos textos antes. Y si
el proyecto va a usarse de forma comercial, conviene que un abogado los revise: son textos propios,
no licencias estándar reconocidas como MIT o GPL.

Las dependencias de terceros conservan su licencia. Las paletas de color de los temas proceden de
[Bootswatch](https://bootswatch.com) (licencia MIT); de ellas se usan solo los valores HEX, sin
copiar su CSS ni su código.
