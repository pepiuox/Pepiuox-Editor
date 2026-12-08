---
author: Pepiuox
branch: main
status: done
---
# El panel se puede usar en móvil y tablet

## Intent

El dueño lo dijo sin rodeos: en móvil y en tablet no se ven los botones de las
acciones, no se puede llegar al botón de crear página y el resto del panel
tampoco se maneja. No era un problema de un navegador concreto ni de un
dispositivo: eran seis fallos de CSS y de JS que se sumaban, más otros dos que
solo aparecieron al mirar el panel pintado de verdad en un navegador.

**1. La tarjeta recorta lo que no le cabe.** `maker.css` declara
`.card { overflow: hidden }` dos veces (líneas 1128 y 3609 del original). Es lo
correcto para que las esquinas redondeadas no se rompan, y es letal para una
tabla de ocho columnas: en pantalla estrecha la tabla se cortaba en seco y la
última columna —la de las acciones: Builder, Editar, Ver, Eliminar— quedaba
fuera y sin forma de llegar a ella. Dieciocho vistas tenían tablas sin
`.table-responsive`: diecisiete sin ningún contenedor con desplazamiento y una
—`security/login_attempts`— con solo una de sus tres tablas cubierta. En total,
26 tablas recortadas. **Medido en navegador: 0 de 16 botones de acción
alcanzables a 375, 768 y 834 px.**

**2. El botón «Nueva» se salía de la cabecera.** En `views/pages/index.php` la
cabecera de la tarjeta lleva cuatro botones en un `<div class="d-flex gap-2">`.
`.card-header` ya hace `flex-wrap: wrap`, pero el grupo interno no: la fila se
estiraba más allá del ancho de la tarjeta y el recorte del punto 1 escondía el
último, que era justo «Nueva». **Medido: a 375 px el botón quedaba fuera del
área visible.**

**3. La franja de tablet estaba rota.** `views/partials/sidebar.php` imprime un
`@media (max-width: 991.98px)` que saca el menú de pantalla con
`transform: translateX(-100%)`. Pero el margen que deja su hueco,
`.main { margin-left: 280px }`, solo se anulaba en `@media (max-width: 768px)`
(maker.css, 3208). Entre 769 y 991 px el resultado es el peor: menú invisible
**y** 280 px de hueco vacío a la izquierda, con el contenido comprimido a la
mitad. **Medido: a 834 px, `margin-left: 280px` con el menú fuera de pantalla.
Ahora: 0 px.**

**4. Un clic en el menú ejecutaba dos manejadores.** `public/assets/js/app.js` y
un `<script>` en línea al final de `views/partials/sidebar.php` registraban
`click` sobre el mismo `#toggleSidebar`, con criterios distintos: el primero
cortaba en 768 px y usaba las clases `active` / `collapsed`; el segundo cortaba
en 992 px y usaba `sidebar-open`. Un solo clic abría el cajón y, a la vez,
plegaba el menú a 70 px y escribía la preferencia en `localStorage`.

**5. Cinco variables CSS del panel no existían.** Los estilos en línea de
`topbar.php` y `sidebar.php` (51 referencias) usan `--border-color`,
`--text-main`, `--accent-light`, `--text-muted-light` y `--bg-main`. Esas cinco
las define `public/assets/css/public-site.css`, el CSS del sitio público, que el
panel no carga. En el panel eran propiedades vacías: sin bordes de separación,
sin color de hover y sin fondo en el ítem activo del menú.

**6. Una regla de la topbar apagaba etiquetas de todo el documento.** En
`topbar.php`, `@media (max-width: 991.98px) { .btn-ghost span { display: none
!important } }`. El selector no estaba acotado a la topbar.

Y dos más que solo se ven con el panel pintado:

**7. El filtro activo era ilegible.** En la lista de Páginas, «Todas» —el filtro
seleccionado por defecto— se pintaba con `color: rgb(33, 37, 41)` sobre la
tarjeta `#151d27`. **Contraste medido: 1.02:1.** Seguía en el DOM, ocupaba su
sitio y respondía al clic, pero era invisible. Causa: Bootstrap trae
`.btn.active { color: var(--bs-btn-active-color) }` con especificidad (0,2,0) y,
en un `.btn` sin variante, ese token vale el color de cuerpo `#212529`; le gana
a `.btn-ghost` (0,1,0) del tema. **Ahora: 6.49:1, por encima del 4.5:1 de AA.**

**8. En tablet el menú se abría sin telón.** `maker.css` tenía
`@media (min-width: 769px) { .sidebar-overlay { display: none !important } }`,
escrito cuando el cajón solo existía por debajo de 768 px. Con el corte real en
992 px, entre 769 y 991 el menú entraba, el fondo quedaba bloqueado y no había
ni oscurecido ni superficie donde tocar para cerrar. **Medido: `overlay: none`
con el cajón abierto a 834 px. Ahora: `block`.**

Vale la pena porque el panel es la herramienta de trabajo: si el botón de
guardar o el de crear no aparecen, el producto no existe para quien lo usa desde
una tablet.

## Scope

**Dentro:**

- `public/assets/css/maker.css`: sección nueva **§22 Adaptabilidad · móvil y
  tablet**, al final del archivo, después del bloque de rediseño (documentado en
  el propio archivo):
  - §22.1 alias de los cinco tokens que faltaban, como referencias a los tokens
    reales del panel.
  - §22.2 contención horizontal (`min-width: 0` en `.wrapper`, `.main` y
    `.main-content`), `margin-left: 0` en `.main` por debajo de 992 px, un único
    estado visible del menú (cajón) y **telón visible en toda la franja de
    tablet**.
  - §22.3 `.table-responsive` con desplazamiento táctil y **columna de acciones
    fija** al borde derecho.
  - §22.4 cabeceras de tarjeta y sus grupos internos con `flex-wrap`.
  - §22.5 topbar con título recortable (elipsis).
  - §22.6 móvil: sin margen duplicado por tarjeta, filas de botones que se
    reparten el ancho.
  - §22.7 área táctil (40/36/44 px) y `font-size: 16px` en campos para evitar el
    zoom de iOS.
  - §22.8 impresión.
  - §22.9 estado «activo» de `.btn-ghost`, con color de acento y anillo interior
    (no se usa solo el color: WCAG 1.4.1).
  - Los `!important` de esta sección son deliberados y están comentados: los
    bloques `<style>` de `sidebar.php` y `topbar.php` se imprimen **después** de
    `maker.css`, así que sin `!important` ganarían por orden.

- `public/assets/js/app.js`: un solo dueño del botón de menú, `MOBILE_MAX = 991`
  alineado con el media query, apertura con bloqueo del desplazamiento del
  fondo, cierre con `Escape`, cierre al pasar a escritorio y plegado a columna
  de iconos en escritorio.

- `views/partials/sidebar.php`: se retira el `<script>` en línea duplicado (161
  líneas). Su CSS se queda; las reglas `.sidebar.sidebar-collapsed` quedan sin
  uso y se anotan como deuda.

- `views/partials/topbar.php`: la regla de ocultar etiquetas se acota a
  `.topbar .btn-ghost > span:not(.lang-flag)`. Efecto secundario deseado: la
  bandera del idioma activo ya no desaparece en tablet.

- `views/pages/index.php`: `flex-wrap` en el grupo de filtros; tabla dentro de
  `.table-responsive`; `<th scope="col">`; acciones con `d-inline-flex` y
  `flex-nowrap`; `aria-label` en los tres botones que solo llevan icono;
  `rel="noopener"`; `class="d-inline"` en lugar de `style="display:inline"`.

- `views/pages/create.php`, `views/pages/edit.php`: `flex-wrap` en las barras de
  acciones.

- `.table-responsive` añadido a las 26 tablas que no lo tenían, en 18 archivos.
  Solo se añadió el `<div>` de apertura y el de cierre: cero líneas borradas,
  cero cambios en clases, atributos, textos ni PHP.

- `tests/paneles/vista.php` (nuevo): pinta vistas completas del panel —con
  layout— usando el Super Admin real de la base y las guarda en
  `storage/preview/`. Es el arnés con el que se hizo la verificación visual.

- `.gitignore`: se ignoran `.edge-cdp/` y `.edge-profile/`, los perfiles
  temporales del navegador.

**Fuera, con motivo:**

- `views/pages/builder.php` y `public/assets/css/builder.css`. El constructor
  visual es un documento HTML completo por su cuenta (su propio `<!DOCTYPE>`,
  sin pasar por `views/layouts/admin.php`) y ya tiene su capa responsive
  (5 `@media`). Un editor de arrastrar y soltar no es usable en un teléfono por
  mucho CSS que se le ponga; rediseñarlo es otro cambio, con su propia decisión.
- Las reglas `.sidebar.sidebar-collapsed` del CSS en línea de `sidebar.php`. Ya
  eran inalcanzables antes de este cambio y siguen sin uso. Limpieza, no
  corrección.
- Consolidar `maker.css` (dos `:root`, tres bloques `.sidebar`, dos `.table`).
  Este cambio **añade** la última capa en vez de reescribir las anteriores,
  igual que hizo el rediseño del 2026-11-02. Consolidar es un trabajo propio.
- `app/bootstrap.php`, línea 66: `new Security()` sin el `Database` que exige su
  constructor. Es un fallo **de backend**, encontrado por el log del servidor
  durante esta verificación, no por el CSS. Ver *Fuera de alcance, y pendiente*.

## Checklist

- [x] Revisado `maker.css` completo (3751 líneas) y los dos partials del layout.
- [x] Confirmado que las cinco variables faltaban de verdad en el CSS del panel.
- [x] Confirmado que el margen de `.main` solo se anulaba por debajo de 768 px.
- [x] Confirmado que dos manejadores distintos se registraban sobre
      `#toggleSidebar`.
- [x] Descartado un falso positivo: el `overflow: hidden` en línea de
      `.sidebar` **no** rompe el desplazamiento del menú, porque
      `.sidebar-nav` tiene `flex: 1; overflow-y: auto`. No se tocó.
- [x] 26 tablas envueltas en 18 archivos, sin doble envoltura.
- [x] `php -l` sobre los 24 archivos PHP modificados o nuevos: sin errores.
- [x] `node --check public/assets/js/app.js`: sin errores.
- [x] `maker.css`: 635 `{` y 635 `}`, profundidad final 0.
- [x] Toda variable `var(--x)` usada en `maker.css`, `sidebar.php` y
      `topbar.php` está definida en `maker.css` (0 sin definir).
- [x] Utilidades de Bootstrap usadas nuevas (`visually-hidden`,
      `d-inline-flex`, `flex-nowrap`, `gap-1`, `flex-wrap`) presentes en la copia
      local (Bootstrap 5.3.9).
- [x] **Servidor levantado** (`php -S 127.0.0.1:8899 -t public tests/dev-router.php`):
      `/` 200, `/login` 200, `/admin` 302 a `/login`, `/assets/css/maker.css` 200.
- [x] **Panel pintado y medido en navegador real** (Edge 158 en modo headless con
      emulación de dispositivo por CDP) a 375, 768, 834 y 1280 px, en cinco
      pantallas, antes y después.
- [x] **Interacción del menú probada con clics reales** a 375, 834 y 1280 px.
- [x] **Contraste calculado** con la fórmula WCAG del filtro activo.
- [x] Suites de regresión del proyecto en verde.
- [ ] Sin probar en Safari/iOS ni en Firefox: solo motor Chromium.

## Evidence

### Estado del servidor y del árbol

```
/                                      200  30 437 bytes
/login                                 200   2 382 bytes
/admin                                 302  -> /login
/assets/css/maker.css                  200  84 822 bytes
php -l (24 archivos)                   No syntax errors detected
node --check app.js                    OK
maker.css braces                       open=635 close=635, depth 0
variables CSS sin definir              0  (antes: 5)
tablas sin contenedor                  0  (antes: 26 en 18 archivos)
```

### Antes / después, medido en navegador

Edge 158 headless con `Emulation.setDeviceMetricsOverride` (ancho CSS exacto;
`mobile: true` hasta 834 px, que además activa `pointer: coarse`). «Alcanzable»
significa: dentro del ancho visible **y** `document.elementFromPoint()` en su
centro devuelve el propio botón, es decir, no está tapado ni recortado.

| Ancho | «Nueva» antes | «Nueva» ahora | Botones de acción antes | ahora | `margin-left` de `.main` antes | ahora |
|-------|---------------|---------------|-------------------------|-------|--------------------------------|-------|
| 375   | fuera         | visible       | 0 / 16                  | 16 / 16 | 0 px                         | 0 px  |
| 768   | visible       | visible       | 0 / 16                  | 16 / 16 | 0 px                         | 0 px  |
| 834   | visible       | visible       | 0 / 16                  | 16 / 16 | **280 px**                   | **0 px** |
| 1280  | visible       | visible       | 16 / 16                 | 16 / 16 | 280 px                       | 280 px |

Desbordamiento horizontal de la página: **0 px** en 375, 768 y 834 (también
antes: el daño lo hacía `overflow: hidden`, que recorta sin avisar, no un scroll).

Tabla de Páginas a 375 px: **908 px de contenido en una caja de 349 px**. Antes
se cortaba en seco; ahora desplaza dentro de `.table-responsive` y la columna de
acciones viaja fija a la derecha (`position: sticky`).

### Interacción del menú, con clics reales

```
375 px   cerrado x=-280  -> clic -> x=0, overlay block, body overflow hidden
         -> Escape -> x=-280, overlay none, overflow visible
         -> clic -> x=0 otra vez                     (un clic = una acción)

834 px   idéntico. El overlay faltaba antes del arreglo (min-width: 769px lo ocultaba)

1280 px  280 px -> clic -> 70 px con margin-left 70 px -> clic -> 280 px
         (Escape no hace nada, que es lo correcto: no hay cajón)
```

### Contraste del filtro activo (WCAG 2.1)

```
antes    rgb(33,37,41) sobre #1a2430           ->  1.02 : 1
ahora    rgb(0,212,170) sobre rgb(23,57,63)    ->  6.49 : 1   (AA exige 4.5)
filtros inactivos rgb(148,163,179) sobre #1a2430 -> 6.09 : 1
```

### Suites de regresión del proyecto (276 comprobaciones, 0 fallos)

```
tests/public-layout/check.php    36
tests/rutas/check.php            23
tests/seguridad/check.php        82
tests/vendor/check.php           21
tests/sitemap/check.php          17
tests/footer/check.php           30
tests/paneles/menu.php           67
                                ---
                                276 comprobaciones, 0 fallos
```

Las capturas de la verificación están en `storage/preview/shots/` (ignorado por
git) y la medición completa en `storage/preview/medicion-despues.json` y
`storage/preview/medicion-antes.json`.

## Fuera de alcance, y pendiente

El log del servidor de desarrollo, en **cada petición**, dice:

```
[bootstrap] Security no disponible: Too few arguments to function
            App\Core\Security::__construct(), 0 passed in app/bootstrap.php on line 66
[bootstrap] FileManagerService no disponible: ... argument #4 ($security)
            must be of type App\Core\Security, null given
```

`app/bootstrap.php:66` hace `new Security()`, pero el constructor es
`__construct(Database $db, ?string $encryptionKey = null)`. El servicio de
seguridad nunca se crea, y sin él tampoco el gestor de archivos. La aplicación
responde porque esas dependencias se capturan con `try/catch`, pero llegan
nulas. Es un fallo de backend, anterior a este cambio y ajeno al CSS: no se ha
tocado. La corrección apunta a `new Security($db)`, y hay que comprobar antes
qué espera del segundo parámetro.

## Next

1. **Decidir sobre `app/bootstrap.php`.** Es el único fallo real que queda
   abierto de la verificación: dos servicios se intentan registrar en cada
   petición y fallan siempre.
2. **Probar en Safari/iOS y Firefox.** Todo lo medido es Chromium. En iOS hay
   dos cosas que solo se comprueban allí: el `16px` de los campos (zoom al
   enfocar) y el comportamiento de `position: sticky` dentro de una tabla con
   desplazamiento.
3. **Deuda de limpieza de `maker.css`**: dos `:root`, tres bloques `.sidebar`,
   dos `.table`, más las reglas muertas `.sidebar.sidebar-collapsed`.
4. **Decisión sobre el constructor visual en móvil.** Hoy se abre pero no se
   opera con comodidad: avisar, ofrecer solo metadatos, o rediseñarlo. Es una
   decisión de producto.
