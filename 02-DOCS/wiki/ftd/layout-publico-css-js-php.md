---
author: Pepiuox
branch: main
status: done
---
# El documento público: CSS, HTML, JS y PHP en su sitio

## Intent

El dueño fijó cinco reglas para el render de las páginas públicas de la web:

1. El CSS va en el `<head>`, en su propia etiqueta `<style>`.
2. El contenido HTML se queda como está.
3. El JS va al final, en su propia etiqueta `<script>` antes de `</body>`.
4. El PHP va debajo de la etiqueta `<body>`.
5. Si no hay CSS, JS ni PHP, no se imprime la etiqueta vacía.

Las reglas 2 y 4 no se cumplían, y las otras tres solo a medias.

`PageRenderer::buildPageHtml()` concatenaba las tres piezas dentro de un mismo
`<div>`: la hoja de la página salía en mitad del `<body>` (después de la navbar y
antes del `<main>`) y su JavaScript se ejecutaba antes del pie. El PHP guardado en
`pages.content_php` no se imprimía **en ningún sitio**: el editor lo ofrecía, la
tabla lo guardaba y la web pública lo ignoraba.

Además, `buildPageHtml()` solo pintaba el `<style>`/`<script>` si había contenido,
pero `PageService::buildHtml()` (sin llamadas, ver *Fuera*) los pintaba siempre, y
las tres vistas previas del editor (`editor.php`, `builder.php`, `templates/version.php`)
imprimían un `<style></style>` vacío cuando la página no tenía CSS.

Vale la pena porque el orden de un documento HTML no es cosmético: un `<style>`
dentro del `<body>` obliga al navegador a repintar, y un `<script>` en mitad del
cuerpo bloquea el análisis del resto de la página.

## Scope

**Dentro:**

- `app/Services/PageRenderer.php`: `buildPageHtml()` devuelve **solo** marcado y
  aparece `pageAssets()`, que entrega las cuatro piezas por separado (html, css,
  js, php). Se retiran los dos «optimizadores» con expresiones regulares.
- `app/Services/PagePhpSnippet.php` (nuevo): ejecuta el bloque PHP con búfer,
  registra las excepciones en el log y no las enseña al visitante.
- `app/Controllers/PublicController.php`: pasa `pageCss`, `pageJs` y `pagePhp` al
  layout.
- `views/public/layout.php`: `<style id="page-css">` en el `<head>`; PHP justo
  debajo de `<body>`; `<script id="page-js">` como última etiqueta antes de
  `</body>`; las tres condicionadas a que haya contenido. El pie compuesto con el
  constructor visual deja de imprimir su CSS y su JS en mitad del cuerpo: se
  suman a las piezas de la página.
- `config/config.php`: interruptor `public_page_php` (activado por defecto,
  apagable con `PUBLIC_PAGE_PHP=false`).
- `views/public/landing_styles.php` (nuevo) y `views/public/landing.php`: la
  portada comercial traía su hoja en un `<style>` de 209 líneas dentro del
  marcado, así que cuando la portada está activa el CSS de la página principal
  viajaba en mitad del `<body>`. La hoja se mueve a su propia vista y el
  controlador la entrega al layout como `pageCss`. El CSS se trasladó sin tocar
  una regla: 64 selectores `.landing-*` antes y después.
- `views/pages/editor.php`, `views/pages/builder.php`, `views/templates/version.php`:
  las vistas previas no imprimen `<style>` ni `<script>` vacíos y retiran las
  etiquetas `<body>` del marcado guardado, igual que el sitio publicado.
- `tests/public-layout/check.php` (nuevo): 32 comprobaciones sin MySQL ni servidor.

**Fuera, con motivo:**

- `public/page.php`. Ya estaba roto antes de este cambio: llama a
  `PageRenderer::getPageContent()`, `getPageSeoTitle()` y `getPageSeoDescription()`,
  que no existen en la clase, así que muere con un error fatal. Es el hermano
  antiguo del render público y las rutas `/page` ya apuntan a `PublicController`
  (deuda 17). Arreglarlo es otro cambio, con su propia decisión: reparar o retirar.
- `PageService::buildHtml()` / `PagePublicService` / `PagePublicervice-ai.php`.
  `PageService::render()` no tiene ni una llamada en todo el proyecto, y los otros
  dos piden `layouts.public`, un archivo que no existe, y tampoco están
  enrutados. Son tres copias del mismo renderizador. Convergerlas es un cambio
  de arquitectura, no de layout.
- `views/partials/cookie-banner.php`, que imprime su `<style>` al final del
  `<body>`. Es cromo del sitio, no de la página, y solo se pinta cuando hay
  medición con cookies configurada y el visitante no ha decidido. Se deja como
  está y se anota aquí.
- `PageService::buildHtml()` ejecuta `content_php` con `eval()` y consulta el
  permiso dentro del render (`Auth::can('pages.edit')`). Ese camino está muerto;
  no se toca. El debate sobre el permiso se resuelve en la deuda 19.
- Cualquier cambio de esquema, de rutas o de permisos.

## Checklist

- [x] El CSS de la página se imprime en un `<style>` propio dentro del `<head>` —
      comprobado: `tests/public-layout/check.php`, «el CSS de la página va dentro
      del `<head>`» y «va después de los estilos del sistema».
- [x] El HTML de la página se pinta igual que antes — comprobado: «buildPageHtml
      conserva el marcado del contenido» y «el HTML de la página va en el `<main>`».
- [x] El JS de la página se imprime en un `<script>` propio al final, después del
      pie y antes de `</body>` — comprobado: tres comprobaciones de orden.
- [x] El PHP guardado se ejecuta justo debajo de `<body>` — comprobado: «el PHP se
      ejecuta debajo de `<body>`» y «el PHP va antes que la navbar».
- [x] Una página sin CSS, sin JS y sin PHP no imprime ninguna de las tres etiquetas
      — comprobado: cuatro comprobaciones, incluido el caso de solo espacios.
- [x] El CSS y el JS llegan íntegros (sin minificar a ciegas) — comprobado:
      `content: " "` y `https://…` sobreviven.
- [x] Un bloque PHP que lanza una excepción no rompe la página ni enseña el error —
      comprobado: «una excepción no propaga el error y deja lo impreso».
- [x] `php -l` limpio en los archivos tocados y en los dos nuevos.
- [x] La portada comercial tampoco lleva su CSS en el cuerpo — comprobado:
      bloque 7 de `tests/public-layout/check.php`; y el traslado no perdió ni una
      regla (64 selectores `.landing-*` antes y después).
- [x] Las pruebas que ya existían siguen pasando: `tests/footer/check.php` (30/30) y
      `tests/rutas/check.php` (23/23).

## Evidence

**1. La comprobación nueva, que es la que mide las cinco reglas.**

```
php tests/public-layout/check.php
```

```
== 1. El renderizador ya no mezcla las piezas ==
  OK    buildPageHtml no imprime <style>
  OK    buildPageHtml no imprime <script>
  OK    buildPageHtml conserva el marcado del contenido
  OK    las etiquetas <body> del editor se retiran
== 2. CSS y JS llegan íntegros ==
  OK    el CSS conserva `content: " "`
  OK    el CSS conserva la URL del fondo
  OK    el JS conserva la URL completa
  OK    un `</script>` dentro del JS no cierra el bloque
== 3. El PHP de la página se ejecuta ==
  OK    un bloque vacío no imprime nada
  OK    un bloque con echo devuelve su salida
  OK    el bloque puede mezclar PHP y HTML
  OK    una excepción no propaga el error y deja lo impreso
== 4. El documento público ordena las piezas ==
  OK    el CSS de la página existe y tiene su etiqueta
  OK    el CSS de la página va dentro del <head>
  OK    el CSS de la página va después de los estilos del sistema
  OK    el HTML de la página va en el <main>
  OK    el PHP se ejecuta debajo de <body>
  OK    el PHP va antes que la navbar
  OK    el JS de la página existe y tiene su etiqueta
  OK    el JS va después del pie
  OK    el JS va antes de </body>
  OK    el JS va después del bundle de Bootstrap
== 5. Sin CSS, sin JS y sin PHP no se imprime nada ==
  OK    no hay etiqueta de CSS de página
  OK    no hay etiqueta de JS de página
  OK    no hay PHP ejecutado
  OK    solo queda el <style> del sistema, ninguno de la página
  OK    CSS/JS/PHP con solo espacios no imprimen etiqueta
== 6. Una página con HTML vacío no rompe el documento ==
  OK    se pinta el aviso de página en construcción
  OK    el documento sigue cerrando bien
== 7. La portada tampoco lleva CSS en el cuerpo ==
  OK    el marcado de la portada no trae <style>
  OK    la hoja de la portada viene sin etiquetas
  OK    la hoja conserva las reglas de la portada

Resultado: 32 comprobaciones, 0 fallos
```

La prueba no necesita MySQL: sustituye la conexión por un SQLite en memoria con la
tabla `settings` vacía, así que los servicios de configuración devuelven sus
valores por defecto. La única escritura en `App\Core\Database::$instance` es la
inyección del PDO de sustitución, hecha con reflexión y solo dentro de la prueba.

**2. El orden, medido sobre el documento real, no sobre el código.** Las
comprobaciones del bloque 4 comparan posiciones (`strpos`) en el HTML generado:
el `<style id="page-css">` queda antes de `</head>`; el resultado del PHP, después
de `<body class="public-site">` y antes de `<nav `; el `<script id="page-js">`,
después de `</footer>`, después de `bootstrap.bundle.min.js` y antes de `</body>`.

**3. `php -l` en todo lo tocado.**

```
app/Services/PageRenderer.php          No syntax errors detected
app/Services/PagePhpSnippet.php        No syntax errors detected
app/Controllers/PublicController.php   No syntax errors detected
config/config.php                      No syntax errors detected
views/public/layout.php                No syntax errors detected
views/public/landing.php               No syntax errors detected
views/public/landing_styles.php        No syntax errors detected
views/pages/editor.php                 No syntax errors detected
views/pages/builder.php                No syntax errors detected
views/templates/version.php            No syntax errors detected
tests/public-layout/check.php          No syntax errors detected
```

Un detalle que costó dos intentos y queda anotado para el siguiente: dentro de un
comentario `//` no se puede escribir la secuencia de cierre de PHP. Cierra el modo
PHP de verdad y el archivo deja de compilar. En `PagePhpSnippet.php` los
comentarios la describen con palabras.

**4. El CSS de la portada se movió sin tocar una regla.** Comparación por hash
SHA-256 del bloque que estaba entre `<style>` y `</style>` en `HEAD` y del que
ahora sirve `views/public/landing_styles.php`:

```
CSS en HEAD : 8720 bytes  732679C60FDDB78D3C7253DC77B01837C9C0DE7BA818ACCB79A594CC3F3CEAB9
CSS movido  : 8720 bytes  732679C60FDDB78D3C7253DC77B01837C9C0DE7BA818ACCB79A594CC3F3CEAB9
identicos: True
```

**5. Lo que ya existía y sigue en pie.**

```
php tests/footer/check.php   -> Comprobaciones: 30 · Fallos: 0
php tests/rutas/check.php    -> Comprobaciones: 23 · Fallos: 0
```

**6. Lo que falla y no es de este cambio.** `tests/seguridad/check.php` da 43
comprobaciones con **1 fallo**: `AnalyticsController::providers` y
`AnalyticsController::saveProviders` no están en `config/permissions.php`
(deuda 20). El diff de este cambio no toca `config/routes.php`,
`config/permissions.php` ni ese controlador, así que el fallo ya estaba.

**7. Evidencia que NO se pudo obtener: el render por HTTP contra la base de datos
real.** No hay MySQL alcanzable en esta máquina (`SQLSTATE[HY000] [2002] No
connection could be made because the target machine actively refused it`), así que
no se pudo pedir `/inicio` a un `php -S` con la base de datos de desarrollo. Lo
verificado es el documento que produce el layout con la configuración por defecto,
no una página real guardada en la tabla. Queda pendiente abrir el sitio y confirmar
con una página que tenga CSS y JS guardados.

## Next

1. Abrir el sitio con una página real que tenga `content_css` y `content_js` y
   comprobar en el navegador que el orden se ve como dice la prueba.
2. Decidir el permiso del PHP: hoy basta `pages.edit` para ejecutar código en el
   servidor (deuda 19). La propuesta es un permiso propio (`pages.edit_php`), como
   ya existe `templates.edit_php`, y re-check en el controlador al guardar.
3. Decidir qué se hace con las tres copias muertas del renderizador
   (`PageService::render()`, `PagePublicService`, `PagePublicervice-ai.php`) y con
   `public/page.php`.
4. Mapear las dos acciones de `AnalyticsController` (deuda 20).
