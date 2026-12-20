# Cambios · PePiuoX Editor

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/).
El número de versión vive en `config/config.php` (`app_version`) y lo estampa
`01-TOOLS/despliegue/build-backup.php` en el archivo `VERSION` de cada paquete.

---

## [Sin publicar]

### Añadido

- **Módulo de backup lógico de base de datos (web y CLI).** Nuevo
  `app/Services/DatabaseBackupService.php`: volcado SQL `.sql.gz` portable sin
  `mysqldump`, con transacción de lectura, escritura atómica `.tmp` → destino,
  `CREATE TABLE` + `INSERT` de todas las tablas base, y vistas, triggers,
  funciones y procedimientos si la cuenta MySQL tiene privilegios para leerlos
  (si no, se omiten con aviso, nunca rompen el backup). Devuelve tamaño,
  SHA-256, tablas, filas, objetos y avisos.
  - **Web:** `BackupService::create('database'|'full')` delega el volcado en el
    nuevo servicio; la pantalla **Backups** mantiene la opción «Solo BD» y
    muestra los avisos por flash. La restauración usa `SqlScriptService::split`
    para entender `DELIMITER ;;` y los triggers/rutinas.
  - **CLI:** `php bin/db-backup.php [--output=DIR] [--keep=N] [--json]`.
    `--keep=N` rota los backups `db_*.sql.gz` del directorio de salida.
  - Verificado: `tests/backup/database-backup-test.php` → **16/16** (dos bases
    temporales: volcado y restauración de tabla, vista, trigger, comillas,
    punto y coma, saltos de línea, NULL, decimales y Unicode). Volcado real por
    CLI: 53 tablas, 638 filas, 89,8 KB; vistas/triggers omitidos con aviso
    porque la cuenta de la aplicación tiene permisos mínimos. Ficha:
    `02-DOCS/wiki/ftd/backup-base-de-datos.md`.
- **Módulo de instalación web y CLI.** `InstallerService` y `SqlScriptService`
  concentran la instalación: requisitos reales de escritura, creación o
  reutilización de la base, importación de `db/install/initial_database.sql`
  (817 sentencias; soporta `DELIMITER`, triggers, funciones, procedimientos,
  vistas y comentarios ejecutables), creación del primer Super admin con
  `password_hash`, escritura de `01-TOOLS/mysql/.env` con permisos 0600 y
  `APP_KEY`/`CRON_TOKEN` si faltan, registro de versión y `storage/.installed`.
  - **CLI:** `php bin/install.php` con opciones o preguntas interactivas
    (`--help`, `--status`, `--yes`, `--db-*`, `--site-url`, `--admin-*`).
  - **Web:** `/install.php` mantiene token de un solo uso (`--make-token` o
    `INSTALL_TOKEN`), permiso remoto (`--allow-remote` o
    `INSTALL_ALLOW_REMOTE=1`), límite de intentos y autodesactivación 410.
    El formulario añade URL pública y datos del Super admin.
- **Módulo de actualización versionada, solo Super admin.**
  `UpdateService` compara `config/config.php → app_version` con la versión
  registrada en `settings` (`group=system`). Aplica las migraciones
  `db/migrations/*.up.sql` pendientes en orden con códigos idempotentes,
  registra cada una al terminar y no avanza la versión si una falla; no ejecuta
  `.down.sql` ni descarga código. `.up.sql` nuevos se aplican en el siguiente
  despliegue.
  - **Web:** `GET /admin/updates` y `POST /admin/updates/run`; enlace
    «Actualizaciones» en el sidebar solo para `Super admin`. El controlador
    exige rol de sesión y rol real en base de datos `Super admin`, además del
    permiso `updates.manage`; el POST exige CSRF y registra en `audit_logs`.
    Formulario opcional de credenciales MySQL con permiso de esquema, usadas
    solo en esa petición.
  - **CLI:** `php bin/update.php --super-admin=USUARIO_O_CORREO [--dry-run|--yes|--adopt]`;
    exige un Super admin activo en base de datos; `--status` es solo lectura.
  - Verificado en base temporal aislada: instalación completa, 7 migraciones
    marcadas, actualización 1.1.1 → 1.1.2 con migración nueva, idempotencia y
    fallo de migración defectuosa sin registro. `tests/instalacion/instalador-updater-test.php`
    → 26/26. Acceso web: Super admin 200; rol no Super admin 403 en GET y POST.
  - `01-TOOLS/despliegue/build-backup.php` incluye `bin/` en el paquete.
  - Ficha: `02-DOCS/wiki/ftd/instalador-web-cli-y-actualizador.md`.
- **Builder y plantillas arrancan con los paneles cerrados y se abren desde
  botones con nombre en la barra superior.** Antes `builderLeft` y `rightPanel`
  nacían abiertos y ocupaban 280 + 340 px de entrada; además había botones
  icónicos sueltos (uno junto al título y otro junto a Guardar). Ahora ambos
  paneles llevan `collapsed`, `aria-hidden="true"` e `inert` en el HTML inicial.
  En el **builder**, a la izquierda de «Recargar assets» y «Preview», hay cuatro
  botones con texto: **Herramientas**, **Configuración**, **SEO** y
  **Comentarios**. En **plantillas**, a la izquierda de «Versiones», hay dos:
  **Herramientas** y **Configuración**. Cada botón abre su panel, se marca como
  activo, actualiza `aria-expanded` y lo cierra si se pulsa otra vez. En el
  panel derecho del builder, SEO deja de estar al final de Configuración y pasa
  a ser una tercera pestaña propia (`Configuración | SEO | Comentarios`); los
  botones superiores cambian de pestaña sin cerrar el panel y la X, Escape o
  pulsar de nuevo el botón activo lo cierran. Medido en Edge headless a
  1440×900: al entrar, los dos paneles miden 0 px, los botones se ven con su
  nombre, el lienzo del builder ocupa 1440 px y siguen los 308 bloques.
  Herramientas abre a 280 px; Configuración/SEO/Comentarios abren el panel
  derecho a 340 px y cambian de pestaña; al cerrarlos vuelven a 0 px. En
  plantillas, Herramientas y Configuración abren a 280 y 340 px y cierran
  correctamente. La barra cabe a 1024, 1440 y 1920 px sin desbordar; en móvil
  los botones de panel conservan su etiqueta y la barra admite desplazamiento
  horizontal. Ficha y prueba:
  `02-DOCS/wiki/ftd/paneles-builder-plantillas-barra-superior.md`,
  `tests/paneles/editor-panels.php` (23 comprobaciones).
- **Configuración del Sistema con pestañas agrupadas y distribuidas.**
  `/admin/settings/` tenía once pestañas en una fila única sin salto: a 1440 px
  la barra medía 1044 px de ancho pero su contenido 1340 px, así que «Colores»,
  «CSS personalizado» y «Vista previa» quedaban fuera de la tarjeta. Ahora se
  reparten en dos grupos con título y descripción —**Sistema** (General, SEO,
  Cache, Correo) y **Web pública** (Identidad visual, Logotipos e iconos,
  Favicon, Temas, Colores, CSS personalizado, Vista previa)— dentro de una
  cuadrícula `repeat(auto-fit, minmax(138px, 1fr))` que se estira y envuelve
  sola. Cada pestaña es un botón con icono en chip, etiqueta sin cortes a mitad
  de palabra, hover, activo con acento y `:focus-visible`. La cabecera separa
  título/descripción de los botones «Editar la portada» y «Editar el pie», que
  ahora van juntos a la derecha. Teclado: solo la pestaña activa entra en el
  orden de Tab (`tabindex` móvil) y flechas, Inicio y Fin cambian de pestaña y
  mueven el foco. Medido en Edge headless: a **1440 px** las once pestañas caben
  (scrollWidth 1044 = clientWidth 1044, 4 + 7 en dos grupos); a **1024 px** se
  reparten 4 + 4 + 3; a **390 px** van en dos columnas, todas visibles.
- **Ayuda del CSS personalizado actualizada:** indica que se carga en la web
  pública y en el lienzo de GrapesJS, y que `:root` se aplica a
  `body.public-site`.
- **Chart.js 4.6.2 y las fuentes también desde el propio proyecto, y cero
  peticiones a terceros.** Con Chart.js local (panel de analítica y dashboard de
  seguridad) y las fuentes locales, ninguna vista del proyecto referencia ya un
  CDN: verificado con un buscador sobre `app/`, `config/`, `views/` y `public/`, y
  en el navegador con las pantallas reales (`externas: []` en analítica y
  seguridad). `EditorKit` **deja de tener respaldos de CDN**: si el contexto del
  lienzo no llega, se queda sin esas hojas en vez de pedirlas a un tercero por su
  cuenta.
- **La fuente Inter y JetBrains Mono se sirven desde el propio proyecto**, con sus
  `.woff2` y solo los subconjuntos `latin` y `latin-ext`: 136 KB y 44 KB. El panel
  no cargaba ninguna fuente (usaba la del sistema aunque `maker.css` declara Inter);
  ahora la sirve él mismo. La web pública, el editor y el lienzo usan las mismas.
- **CodeMirror, Bootstrap y Bootstrap Icons también se sirven desde el propio
  proyecto.** CodeMirror **5.65.21** (última de la rama 5; la 6 es otra API), con
  sus tres hojas y las quince piezas que usan las pestañas HTML/CSS/PHP/JS;
  Bootstrap **5.3.9** y sus iconos **1.13.2**, con las tipografías de los iconos
  en `fonts/` para que las rutas relativas resuelvan. Afecta al panel, a la web
  pública, al editor de páginas, al de plantillas, al constructor del pie y al
  editor de componentes. El lienzo del editor carga los **mismos** ficheros que
  la web pública, así que desaparece la diferencia de versión entre lo que se
  edita y lo que se publica. Ficha de versiones, licencias y procedimiento de
  actualización en `public/assets/vendor/README.md`.
- **GrapesJS y sus plugins se sirven desde el propio proyecto.**
  `public/assets/vendor/grapesjs/` guarda el núcleo (**grapesjs 0.23.9**, la
  última publicada) con su hoja de estilos y los seis plugins compatibles, cada
  uno en su última versión. El editor ya no depende de jsDelivr para funcionar:
  sin internet, el builder visual sigue arrancando. `public/assets/vendor/grapesjs/README.md`
  documenta versión, origen, licencias y cómo actualizar. Se piden con
  `asset_versioned()`, así que una actualización llega sin pelear con la caché.
- **El lienzo del builder pinta con los estilos del sitio público.** Antes el
  iframe de GrapesJS solo cargaba Bootstrap y las fuentes: se editaba en claro,
  sin los colores de Configuración y sin la tipografía del sitio, así que lo que
  se veía no era lo que se publicaba. Ahora `EditorKit` carga, en este orden,
  la fuente, Bootstrap, `public-site.css` y `/public-theme.css`, y aplica al
  documento del iframe el mismo `data-bs-theme` y el ámbito `body.public-site`
  que usa `views/public/layout.php`. Los tres editores (páginas, plantillas y
  pie) reciben el contexto desde un único parcial.
- **`public/assets/css/public-site.css`**: el sistema visual de la web pública
  sale de dentro de la vista y pasa a ser una hoja cacheable. El layout público
  la enlaza y el lienzo carga la misma URL; una sola definición para los dos.
  La migración es literal: 525 líneas movidas sin cambiar una regla.
- **La vista previa del builder usa esas mismas hojas.** Montaba su propio
  `<head>` con dos CDN a mano, así que previsualizar y publicar daban dos
  páginas distintas. Ahora delega en `EditorKit.previewDocument()`.
- **La fuente Inter se carga en el sitio público.** `public-site.css` la declara
  como primera familia, pero el layout no la pedía: el visitante veía la fuente
  del sistema. Se enlaza con los pesos 400–700, los mismos que usa la hoja.

### Corregido

- **El CSS personalizado con variables `:root` ya se aplica en la web pública y
  en el lienzo de GrapesJS.** `PublicThemeService::scopeNodes()` conservaba los
  comentarios dentro del preludio del selector. Con el CSS guardado
  (`/* VARIABLES CSS */ :root { --color-verde-oscuro: #1B5E20; … }`) el primer
  bloque salía como `body.public-site /* comentario */ :root { … }`: un `:root`
  descendiente de `body`, que nunca coincide. Las variables no existían y las
  utilidades que las usan no pintaban nada. Ahora los comentarios iniciales se
  separan antes de clasificar el selector y se conservan delante de la regla; lo
  mismo para `@media`/`@supports` precedidos de comentario y para comentarios
  entre selectores de una lista. El CSS generado contiene
  `body.public-site { --color-verde-oscuro: #1B5E20; … }`. Verificado en Edge
  headless: en la web pública y en el iframe del builder,
  `getComputedStyle(document.body).getPropertyValue('--color-verde-oscuro')`
  devuelve `#1B5E20` y un elemento `.bg-verde-oscuro` computa
  `rgb(27, 94, 32)`; el iframe lleva `public-site`, la hoja
  `/public-theme.css?v=…` cargada y sigue mostrando 308 bloques. La versión
  (sha1 del CSS generado + personalizado) cambia con la corrección, así que la
  URL versionada de la hoja evita la caché anterior. Pruebas nuevas en
  `tests/public-theme/service-test.php` y `tests/paneles/settings-tabs.php`.
- **El builder y el editor de plantillas vuelven a mostrar los componentes de
  GrapesJS.** Al subir el núcleo a 0.23.9 se dejó `cssIcons: ''` para no pedir
  Font Awesome a un CDN, pero los botones internos de los paneles de GrapesJS
  (`Bloques`, `Capas`, `Estilos`, `Propiedades`, vista previa, pantalla completa
  y exportar) son `<span class="fa fa-…">`: sin esa hoja quedaban vacíos. El
  panel de Bloques existía y los 308 bloques estaban registrados, pero no había
  ningún icono visible para abrirlo; al entrar solo se veía el gestor de estilos
  vacío. `EditorKit.enhancePanels()` traduce esos ocho botones a Bootstrap Icons
  (ya servido en local, sin peticiones externas), les pone `title` y
  `aria-label` en español y abre la pestaña de Bloques al arrancar.
- **Los paneles de GrapesJS tienen un ancho de trabajo y campos completos.**
  `public/assets/css/editor-grapesjs.css` (nuevo, cargado después de GrapesJS y
  de `blocks-library.css`) sustituye el 15 % por defecto por
  `--gjs-left-width: clamp(240px, 25vw, 320px)`, la misma variable que GrapesJS
  usa para el panel y para calcular el ancho del lienzo: a 1920 px el panel pasa
  de 195 a 320 px y el lienzo de 1105 a 980 px, sin solaparse. Los ocho botones
  de barra son ahora botones compactos de 32×32 px con icono centrado, hover,
  estado activo y foco visible. Los rasgos del componente (`Id`, `Title`, …)
  usan `flex: 1 1 0; min-width: 0` en el campo y `min-width: 0` en el input: a
  1920 px los inputs miden 191 px y terminan en 1567 px dentro de un panel que
  acaba en 1580 px, sin ningún elemento desbordado. El gestor de estilos y el
  árbol de capas reciben el mismo tratamiento. La rejilla de bloques de
  `blocks-library.css` pasa de dos columnas fijas a
  `repeat(auto-fill, minmax(84px, 1fr))`: tres columnas de 93×86 px con el panel
  ancho, sin etiquetas cortadas ni tarjetas estiradas. Aplicado al builder de
  páginas, al editor de plantillas y al constructor del pie. Verificado en Edge
  headless a 1920 y 1440 px con clics y arrastre reales: clic en `Estilos`
  muestra 6 sectores y 23 propiedades del `h1` seleccionado en el lienzo, sin
  desbordes; `Capas` pinta el árbol; `Propiedades` muestra sus campos completos;
  y arrastrar el bloque `Text` a una plantilla nueva inserta un componente.
  Ficha: `02-DOCS/wiki/ftd/editor-grapesjs-paneles-visibles.md`.
- **El panel se puede usar en móvil y tablet, medido en navegador.** La capa 22
  de `maker.css` arregla lo que el recorte de las tarjetas escondía: 26 tablas de
  18 vistas quedan dentro de `.table-responsive` y su columna de acciones viaja
  fija a la derecha; el margen de 280 px que dejaba el menú oculto en la franja
  de 769–991 px desaparece; `.main`, `.wrapper` y `.main-content` recuperan
  `min-width: 0`; el título de la topbar se recorta en vez de empujar los
  botones; y las áreas táctiles suben a 40/36/44 px. Medido con Edge y emulación
  de dispositivo a 375, 768, 834 y 1280 px: en la lista de Páginas los botones
  de acción pasan de **0 de 16 alcanzables a 16 de 16** en móvil y tablet, y el
  botón «Nueva» deja de quedar fuera de pantalla a 375 px. Ficha:
  `02-DOCS/wiki/ftd/adaptabilidad-movil-tablet-admin.md`.
- **El filtro activo de las listas ya se lee.** Bootstrap impone
  `.btn.active { color: var(--bs-btn-active-color) }` —(0,2,0) de especificidad—
  y en un `.btn` sin variante ese token vale el color de cuerpo `#212529`; sobre
  la tarjeta oscura el filtro seleccionado quedaba en **1.02:1** de contraste:
  invisible, aunque seguía siendo pulsable. Ahora va con el acento y anillo
  interior (**6.49:1**, por encima del 4.5:1 de AA) sin depender solo del color.
- **El menú lateral responde a un solo manejador.** `app.js` y un `<script>` en
  línea en `views/partials/sidebar.php` escuchaban el mismo `#toggleSidebar` con
  cortes distintos (768 px y 992 px, clases `active`/`collapsed` y
  `sidebar-open`): un clic abría el cajón y a la vez plegaba el menú y escribía
  la preferencia. Se retira el bloque duplicado —161 líneas— y `app.js` se
  alinea con el corte real de la hoja de estilos (`MOBILE_MAX = 991`), con
  cierre por `Escape`, bloqueo del desplazamiento del fondo y plegado a columna
  de iconos en escritorio.
- **El telón del menú vuelve entre 769 y 991 px.** `@media (min-width: 769px)
  { .sidebar-overlay { display: none !important } }` se escribió cuando el cajón
  solo existía por debajo de 768 px; con el corte real en 992 px, en tablet el
  menú entraba sin oscurecido ni superficie donde tocar para cerrar.
- **`App\Core\Security` ya no se inventa la clave en cada petición.**
  `encrypt()`, `decrypt()`, `hash()` y las firmas usan la clave configurada en
  `APP_KEY`; sin ella lanzan una excepción que explica cómo generarla, en vez de
  producir datos cifrados que no se pueden descifrar en la petición siguiente.
  Además `verifySignature()` nunca podía validar nada: la firma incluía `time()`
  y un nonce aleatorio, así que recalcularla daba siempre otro valor. Ahora es
  determinista sobre el texto.
- **`buildServiceContainer()` registra los servicios que dice registrar.**
  `new Security()` iba sin el `Database` que exige su constructor: el
  `ArgumentCountError` lo capturaba el `try/catch`, `security` quedaba en null
  en **todas** las peticiones y, como `FileManagerService` lo exige en su
  argumento #4, el gestor de archivos tampoco se construía. En el mismo bloque
  había un `UserService` que no existe como clase: `class_exists()` devolvía
  false y el servicio quedaba en null sin dejar rastro. El contenedor pasa de
  tres servicios nulos a ninguno.
- **Los proveedores de medición ya tienen permiso declarado.** `AnalyticsController::providers`
  y `::saveProviders` eran las dos únicas acciones del panel fuera del mapa de
  `config/permissions.php`: el controlador ya exigía `settings.manage` con
  `guardManage()`, pero el Router no lo aplicaba desde el mapa, así que quedaban
  como hueco en `tests/seguridad/check.php`. Ahora están mapeadas a
  `settings.manage` —no a `analytics.view`, porque guardan qué scripts de terceros
  se inyectan en la web pública— y el enlace «Proveedores de medición» se oculta a
  quien no puede usarlo, para no ofrecer un enlace que responde 403.
  **Cobertura del mapa: 233 acciones, 0 sin clasificar.**
- **Los plugins de GrapesJS ahora cargan de verdad.** Ninguno se autorregistraba:
  los bundles son UMD y exponen su función en `window[<paquete>].default`, así que
  `plugins: ['gjs-blocks-basic', …]` no encontraba nada y esos bloques
  (formularios, pestañas, código, exportar) faltaban del panel sin ningún error.
  Con GrapesJS 0.23 la API de registro por nombre está obsoleta, así que
  `EditorKit.readyPlugins()` entrega directamente las funciones y cada una lleva
  sus opciones dentro. Resultado medido en un navegador real: **308 bloques**, 69
  categorías, 45 comandos y sin avisos de plugins ausentes.
- **Cuatro URLs del CDN estaban mal y tres apuntaban a ficheros inexistentes.**
  Los paquetes publican `dist/index.js` (no `dist/index.min.js`, que solo
  funcionaba por la minificación automática de jsDelivr) o un fichero con su
  nombre (`grapesjs-tabs.min.js`, `grapesjs-touch.min.js`). Corregidas y
  verificadas una a una.
- **`grapesjs-blocks-bootstrap5` retirado.** Sus tres versiones publicadas
  (0.2.26, 0.2.29, 0.2.31) lanzan «Cannot set property defaults of #<o> which has
  only a getter» con GrapesJS 0.21.10 y dejaban el editor sin arrancar. Es un
  paquete deprecado; los bloques de Bootstrap 5 los aporta la biblioteca propia
  (`public/assets/js/blocks/*.js`). Además, cada plugin se registra envuelto: si
  uno falla al inicializarse ya no se lleva por delante al resto del editor.
- **`filterPlugins` usaba el global `grapesjs`** en vez de `window.grapesjs`, un
  patrón que funciona por accidente en el navegador y rompe en cuanto el código se
  prueba fuera de él.
- **El editor ya no puede quedarse sin bloques por una copia vieja en caché.**
  Los activos del editor (`grapesjs-shared.js`, `blocks-library.js` y su hoja) se
  servían sin `?v=`, así que tras un despliegue el navegador podía ejecutar la
  versión anterior mientras el HTML pedía una API nueva. Ahora van versionados por
  fecha de archivo y las llamadas nuevas (`attachCanvasContext`,
  `previewDocument`) se comprueban con `typeof` antes de usarse: si falta, el
  editor arranca igual y solo se pierde el tema del lienzo.
- **El manejador de errores ya no oculta el error real.** `Router::handleException()`
  pasaba `Throwable::getCode()` a `Response::abort(int)`, y `PDOException`
  devuelve ahí el SQLSTATE como texto (`'42S02'`): el visitante recibía un
  `TypeError` en lugar del fallo. El código se normaliza a un estado 4xx/5xx y el
  detalle técnico solo se muestra con `APP_DEBUG` activo.
- **Sin mensaje, la página de error ya no imprime un párrafo vacío.**

### Eliminado

- **34 archivos muertos del proyecto, 717 KB.** Eran copias que declaraban la misma
  clase que un archivo vivo, versiones antiguas con sufijo (`PagesController-.php`,
  `PagesController1.php`, `PageModel0.php`, `PageService-ai.php`…) y material
  abandonado. Comprobado uno a uno: ni una ruta, ni un `require`, ni una vista los
  referenciaba; el autoloader nunca podía cargarlos porque el nombre del archivo no
  coincidía con la clase. Se van también `views/pages/editor.php` (builder antiguo
  duplicado, sin ruta), `public/page.php` (renderizador público antiguo, con su CSS
  incrustado), tres maquetas de diseño (`public/assets/_*.html`), `collabotarion.js`
  (con la errata, que ninguna vista cargaba), `collaboration.css` y todo
  `private/assets/` (copias de hojas de estilo que nada usaba).
  Se conserva `app/Controllers/PageController.php`: está registrado en
  `app/bootstrap.php`, así que retirarlo obliga a tocar el contenedor y ninguna
  prueba cubre ese archivo. La lista negra de `01-TOOLS/despliegue/build-backup.php`
  se queda como está: si alguno reaparece, el paquete de producción lo sigue
  excluyendo.
- **Font Awesome fuera del editor.** No quedaba ni una clase `fa-*` en bloques,
  vistas ni estilos: la hoja se cargaba para nada. GrapesJS, además, pedía por su
  cuenta Font Awesome 4.7 a cdnjs y enviaba telemetría a `app.grapesjs.com`; las dos
  cosas se desactivan en la inicialización del editor (`cssIcons: ''`,
  `telemetry: false`). Medido en el navegador: **cero peticiones a terceros** al
  abrir el builder.

### Seguridad

- **La aplicación vuelve a conectarse como `web_editor_app`, no como superusuario.** El `.env` de
  esta máquina apuntaba `DB_USER` a `pepiuox`, que tiene `ALL PRIVILEGES ON *.* WITH GRANT OPTION`:
  cualquier fallo de validación en el panel podía convertirse en un `DROP DATABASE`. La cuenta de
  aplicación quedó creada en `localhost` y `127.0.0.1` con **solo** `SELECT, INSERT, UPDATE, DELETE`
  sobre `editor_pepiuox`. Comprobado: conecta, lee, `SHOW FULL TABLES` responde, el panel entra con un
  login real y las cinco operaciones de DDL y `GRANT` se rechazan. `01-TOOLS/mysql/CREDENTIALS.md`
  pasa a describir el estado real —tres cuentas con su alcance, que `DB_ROOT_PASSWORD` no abre `root`
  en esta máquina y que PDO no puede autenticarse como `root` porque el servidor pide
  `auth_gssapi_client`— en lugar del estado anterior, que ya no era cierto.
- **La CSP pasa a nonces: `script-src` ya no admite `'unsafe-inline'`.** Cada
  petición genera un nonce de 16 bytes y lo lleva la cabecera; los **31 bloques
  `<script>` en línea de las vistas** y los que emiten `AnalyticsProvidersService`
  y la redirección de respaldo de `Response` lo llevan en su etiqueta. Un
  `<script>` inyectado sin nonce no se ejecuta: eso es lo que protege frente a la
  inyección por `content_html`. Los 97 manejadores `onclick/onsubmit` siguen
  funcionando porque van por `script-src-attr 'unsafe-inline'`, una directiva
  aparte. **Verificado en Edge con la política real: 0 violaciones y ningún
  `<script>` en línea sin nonce en el builder, el constructor del pie y el login**
  (el editor arranca con sus 308 bloques). Queda abierto `content_js`, que ejecuta
  por diseño, y migrar los manejadores a `addEventListener` para poder retirar
  `script-src-attr`.
- **Las seis acciones POST que faltaban ya comprueban CSRF.** `CSRF::verify()`
  acepta el token en el cuerpo **o** en la cabecera `X-CSRF-Token`; el layout del
  panel publica el token en `<meta name="csrf-token">`, y `app.js` y la barra
  superior lo envían en sus `fetch` con JSON. Guardias añadidas en
  `AuthController::closeOtherSessions`, `NotificationsController` (cuatro métodos)
  y `PagesController::clearAutosave`. **Cobertura: 119 de 119 rutas POST.** De paso,
  el enlace «marcar todas como leídas» de la barra superior era un `<a href>` a una
  ruta POST (daba 405): ahora es un formulario con su token.
- **Las seis rutas de subida de archivos comprueban CSRF en servidor.** Faltaba en
  `TemplatesController::uploadAsset` y en `SettingsController::footerUpload`: sus
  clientes ya enviaban el token, pero el servidor no lo miraba, así que un
  formulario de otro sitio podía subir archivos con la sesión de un administrador.
  El constructor del pie usa ahora `EditorKit.uploadAssets`, un cargador compartido
  que compone el `FormData` con `files[]` y `_csrf_token` y añade los activos al
  gestor; el token llega en `EDITOR_CANVAS.csrf`. La validación de las subidas se
  verificó además con tres casos reales contra `AssetUploadService`: un `.png` que
  en realidad es PHP (**rechazado por `finfo`**), un archivo de 6 MB (rechazado por
  tamaño) y una extensión fuera de la lista blanca (rechazada). Prueba nueva en
  `tests/seguridad/check.php` §S-12, que también vigila que **toda** ruta de subida
  mantenga la comprobación.
- **Cabeceras de seguridad en toda la aplicación.** `App\Core\SecurityHeaders` envía
  `Content-Security-Policy`, `X-Frame-Options`, `X-Content-Type-Options`,
  `Referrer-Policy`, `Permissions-Policy` y `Strict-Transport-Security` (solo por
  HTTPS) desde los dos puntos de entrada. La política acota todo a nuestro origen,
  prohíbe `eval`, bloquea `<object>`, impide reescribir `base-uri`, saca los
  formularios del dominio y declara los cinco dominios de los proveedores de
  medición. Lleva `'unsafe-inline'` porque las vistas usan scripts y estilos en
  línea: la CSP **no sustituye** al saneado de `content_js`, y eso queda escrito en
  el propio archivo y en R-04. **Verificado en Edge con la política aplicada: cero
  violaciones y el editor arranca con sus 308 bloques.**
- **Ejecutar el PHP de una página deja de estar activo por defecto.** Era `true`:
  quien pudiera editar una página ejecutaba código en el servidor. Ahora exige
  `PUBLIC_PAGE_PHP=true` explícito. En la base actual **ninguna página usa ese
  campo**, así que no cambia nada visible.
- **CSRF en la subida de activos del builder.** `PagesController::uploadAsset` no
  comprobaba el token en servidor aunque su cliente ya lo enviaba en el `FormData`.
  Un formulario de otro sitio podía subir archivos con la sesión de un
  administrador. Los siete endpoints que siguen sin comprobación están listados en
  **R-22** con su motivo: en ellos el cliente tampoco manda el token, así que hay
  que cambiar los dos lados a la vez.
- **Dos rutas que apuntaban a métodos inexistentes.** `/admin/users/banned/bulk-ban`
  y `/bulk-unban` llamaban a `BannedUsersController::bulkBan()` y `::bulkUnban()`,
  que nunca existieron: cualquier petición acababa en error. Retiradas (ninguna
  vista las usaba) y el mapa de permisos limpio. `tests/seguridad/check.php`
  comprueba ahora que **las 237 rutas apuntan a un método que existe**.
- **Los proveedores de medición tienen permiso declarado.** `AnalyticsController::providers`
  y `::saveProviders` eran las dos únicas acciones fuera del mapa: ahora exigen
  `settings.manage` (no `analytics.view`, porque guardan qué scripts de terceros se
  inyectan en la web pública), el enlace se oculta a quien no puede usarlo y el
  mapa queda con **0 acciones sin clasificar**.

### Documentación

- **`docs/ESPECIFICACIONES_TECNICAS.md`:** R-03 cerrado, R-04 actualizado (CSP y
  HSTS hechos; queda el XSS de `content_js`), y dos riesgos nuevos: **R-22** (CSRF
  en siete acciones POST, con la lista exacta) y **R-23** (`eval` del PHP de
  página, mitigado al quedar apagado por defecto).

### Pruebas

- `tests/arranque/check.php` (nuevo), 16 comprobaciones: ningún servicio del
  contenedor queda en null, `security` y `fileManager` se construyen,
  `UserService` no vuelve como servicio fantasma, `bootstrap.php` no contiene
  ninguna llamada `new Security()` sin `Database`, `app_key` existe en la
  configuración y —lo que de verdad cubre el fallo— **lo cifrado, firmado y
  hasheado por una instancia se descifra y valida en otra distinta**, que es el
  equivalente a dos peticiones seguidas.
- `tests/paneles/vista.php` (nuevo): pinta vistas completas del panel con el
  layout y el Super Admin real de la base, y las guarda en `storage/preview/`
  para revisarlas en el navegador a cualquier ancho. Es el arnés con el que se
  midió la adaptabilidad de móvil y tablet.
- `tests/builder/canvas.php` y `tests/builder/canvas.test.js`: comprueban el
  orden de las hojas, que el contexto se aplique **solo** al iframe, que se
  reaplique al recargar el frame y que el panel siga sin cargar ninguna hoja
  pública.
- `tests/rutas/error-handler.php`: reproduce el `TypeError` con una excepción
  real de PDO.
- `tests/public-layout/check.php`: actualizado a la hoja compartida.

Sin cambios en la base de datos: la restauración del entorno fue una operación
de recuperación, no una migración del proyecto.

---

## [1.1.1] · 2026-11-03

### Cambiado

- **El paquete de producción incluye `CHANGELOG.md`**: quien recibe el código
  sabe qué cambió sin abrir el repositorio. Lo añade `build-backup.php` a los
  archivos sueltos de cada compilación.

Sin cambios de comportamiento respecto a la 1.1.0.

---

## [1.1.0] · 2026-11-03

Primera publicación con registro de cambios. La 1.0.0 es el estado anterior.

### Añadido

- **Veinticinco temas nuevos** para la web pública, con las paletas de Bootswatch
  v5 (licencia MIT): 36 en total, contando los 11 que ya había. De cada paleta se
  toman solo los valores HEX; no se copia su CSS ni su código. Los colores que no
  llegaban al 4,5:1 que exige el proyecto se han ajustado en luminosidad, 33
  correcciones documentadas. En tres casos hubo que corregir el origen: Quartz
  tiene un fondo tan claro que ni el blanco da contraste suficiente.
- **Proveedores de medición externa**, en `/admin/analytics/proveedores`: Google
  Analytics 4, Google Tag Manager, Yandex Metrica, Microsoft Clarity, Plausible,
  Umami y las verificaciones de Google Search Console y Bing. Se configuran con
  un **identificador**, nunca pegando código: cada valor se valida contra un
  patrón y lo que no encaja se descarta al guardar en lugar de publicarse.
- **Aviso de cookies** que bloquea la medición de verdad. Los proveedores que
  instalan cookies llegan al navegador como `type="text/plain"` y no se ejecutan
  hasta que el visitante acepta. Aparece solo cuando hay algún proveedor con
  cookies configurado; Plausible y Umami no usan cookies y no lo disparan. El
  enlace a la política de cookies se configura en la misma pantalla.
- **Generador del paquete de producción** (`01-TOOLS/despliegue/build-backup.php`):
  construye `backup/` de una pasada y **verifica lo que produce** importándolo en
  una base aislada. Con `--desde-base=<base>` se lleva el sitio ya montado, con
  `--destino=` cambia la carpeta, y con `--dry-run` no escribe nada.
- **Versionado de las publicaciones**: cada compilación escribe un archivo
  `VERSION` con la versión, la fecha, el commit y lo que viaja dentro, y lo
  repite en la cabecera del `INSTALAR.md`.
- Licencias **LULA** y **LAMC** incorporadas al proyecto.

### Cambiado

- `db/install/initial_database.sql` regenerado: **53 tablas** (faltaba
  `footer_designs`), sin cláusulas `DEFINER` y sin `CREATE DATABASE` ni `USE`.
- Los campos de analítica salen de la página de SEO y pasan a su propia pantalla;
  en SEO queda un enlace, para que los mismos datos no tengan dos dueños.
- `.gitignore` excluye `backup/` y `nbproject/`.

### Corregido

- **Activar 2FA fallaba siempre.** El controlador abría una transacción y el
  servicio abría otra encima; PDO no las anida y respondía «There is already an
  active transaction». La activación se revertía entera.
- **Descargar los códigos de recuperación no descargaba**: la página los borraba
  de la sesión al pintarse y el enlace devolvía un 302.
- **Copiar los códigos no copiaba**, y el aviso decía que sí: se llamaba a
  `navigator.clipboard` sin comprobar el contexto seguro, sin `catch` y sin plan B.
- **`Class "CSRF" not found`** en ocho vistas: 14 llamadas sin cualificar al
  espacio de nombres global.
- **Los enlaces de las notificaciones no navegaban.** La URL se guardaba entera en
  la base, así que una notificación creada en desarrollo apuntaba a `localhost`
  para siempre.
- **La importación del SQL se cortaba a la mitad**: de 53 tablas se creaban 35 y
  ninguna vista, disparador ni rutina, por `DEFINER=root@localhost` sin
  privilegios de administrador. También se corrigieron los disparadores envueltos
  en un comentario de versión con otro comentario dentro.

### Eliminado

- `views/private/layout.php`: layout duplicado que nadie renderizaba y donde vivía
  la implementación vieja de Google Analytics. Por eso GA nunca se emitió.

### Seguridad

- La pantalla de proveedores exige el permiso `settings.manage`: integrar un
  proveedor es configuración del sitio, no consulta de métricas.
- Los identificadores de medición y el enlace de la política se validan antes de
  publicarse y se escapan al imprimirse. Probado con un intento de inyección que
  se descarta al guardar.
- La contraseña del superadministrador se genera nueva en cada publicación.

---

## Notas de la publicación 1.1.0

| | |
|---|---|
| Versión | 1.1.0 |
| Base de datos | 53 tablas · 4 páginas · 2 menús |
| Motor | MariaDB 11 o superior |
| Commits | `4850961` y anteriores de la misma tanda |

**Limitaciones conocidas**

- El copiado al portapapeles de los códigos 2FA no se ha probado en un navegador
  real: en el entorno de desarrollo no hay ninguno. Lo que sí está corregido es
  que el fallo ahora se ve en vez de quedarse callado.
- El aviso de cookies **no sustituye** a una revisión legal: cubre el
  consentimiento previo de los proveedores con cookies, pero el texto de la
  política y su contenido son responsabilidad del titular.
