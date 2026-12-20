---
author: PepiuoX
branch: main
status: done
---
# Configuración del Sistema: pestañas ordenadas y CSS personalizado en web y lienzo

## Intent

Mejorar `/admin/settings/` para que las pestañas se lean y se distribuyan bien,
y verificar que el CSS personalizado guardado en **Configuración → CSS
personalizado** se aplica en la web pública y se carga dentro del canvas de
GrapesJS.

## Lo que estaba mal (HECHO OBSERVADO)

### 1. Once pestañas en una fila que no cabía

La vista usaba `<ul class="nav-tabs">` con `maker.css`:
`display:flex; flex-wrap:nowrap` por defecto. Medido en Edge headless a
1440×900 sobre la página real:

- ancho visible de la barra: **1044 px**;
- ancho del contenido: **1340 px** (`scrollWidth` 1340 > `clientWidth` 1044);
- «Colores» quedaba al borde, y **«CSS personalizado» y «Vista previa»
  quedaban fuera** de la tarjeta (x > 1440).

Las etiquetas largas además partían en dos líneas de forma irregular y la
cabecera dejaba el botón «Editar el pie» solo en una segunda línea.

### 2. `:root` con un comentario delante nunca coincidía

El CSS personalizado guardado en la base empieza por un comentario
(`/* VARIABLES CSS — PALETA COMPLETA */`) y continúa con
`:root { --color-verde-oscuro: #1B5E20; … }`. `PublicThemeService::scopeNodes()`
clasificaba el selector sin quitar antes el comentario inicial, así que el
preludio era `/* … */ :root`. Como no era exactamente `:root`, le anteponía el
ámbito y generaba:

```css
body.public-site /* … */ :root { … }
```

Eso significa «un `:root` descendiente de `body.public-site`», que no existe:
las variables no se definían. El fallo afectaba por igual a la hoja pública
`/public-theme.css` y al iframe de GrapesJS, que carga esa misma hoja. Lo mismo
podía ocurrir con un comentario delante de `@media`/`@supports` o entre
selectores de una lista.

## Cambio

### Interfaz (`views/settings/index.php`)

- `$tabGroups` define dos grupos:
  - **Sistema**: General, SEO, Cache, Correo.
  - **Web pública**: Identidad visual, Logotipos e iconos, Favicon, Temas,
    Colores, CSS personalizado, Vista previa.
- Cada grupo se pinta como `<section class="ppf-tab-group">` con título, icono
  y una frase de ayuda; dentro, `<div class="ppf-tab-list" role="tablist">`
  con `display:grid; grid-template-columns:repeat(auto-fit, minmax(138px, 1fr))`.
  Las pestañas se reparten el ancho del grupo y envuelven solas.
- Cada pestaña conserva `id`, `data-tab`, `role="tab"`, `aria-selected`,
  `aria-controls` y `aria-labelledby` en su panel; ahora el botón contiene un
  chip de icono (`ppf-tab-icon`, 26 px) y una etiqueta (`ppf-tab-label`) que no
  parte palabras.
- Estados: reposo, hover, activo con acento y anillo interior, y
  `:focus-visible` con contorno de 2 px.
- Cabecera: `.ppf-header-text` agrupa título y descripción y
  `.ppf-header-actions` agrupa los dos botones de portada y pie.
- Todos los estilos nuevos usan prefijo `ppf-` y viven en el `<style>` de esta
  vista; no se modifica `maker.css` ni otras pantallas.

### Teclado (`public/assets/js/settings-public.js`)

- `activateTab()` aplica `tabIndex` móvil: solo la activa es tabulable.
- `ArrowRight`/`ArrowDown` avanzan, `ArrowLeft`/`ArrowUp` retroceden con salto
  circular, `Home` va a la primera y `End` a la última; la pestaña destino se
  activa y recibe el foco.

### CSS personalizado (`app/Services/PublicThemeService.php`)

- `scopeNodes()` separa con una expresión regular los comentarios `/* … */`
  iniciales del preludio, los conserva en `$leading` y clasifica el selector
  limpio. Los vuelve a emitir delante de la regla transformada.
- Los comentarios entre selectores de una lista se eliminan solo para
  clasificar cada selector.
- Resultado para el CSS guardado:
  `/* … */ body.public-site { --color-verde-oscuro: #1B5E20; … }`.
- No se toca el CSS del usuario ni la base de datos. `version()` incluye
  `css()` + `customCss()`, así que la URL `?v=` y el `ETag` cambian y el
  navegador no reutiliza la hoja anterior.
- La ayuda visible de la pestaña CSS ahora indica que el CSS se carga en la web
  pública y en el lienzo de GrapesJS, y cómo se trata `:root`.

### Pruebas

- `tests/public-theme/service-test.php`: tres comprobaciones nuevas de
  comentarios antes de `:root`, antes de `@media` y dentro de una lista de
  selectores.
- `tests/paneles/settings-tabs.php` (nuevo): 12 comprobaciones estáticas de las
  once pestañas, los dos grupos, la cuadrícula, la cabecera, el teclado y la
  ayuda del CSS.

## Evidencia

### Sintaxis

`php -l` de `views/settings/index.php`, `app/Services/PublicThemeService.php` y
`tests/paneles/settings-tabs.php`; `node --check` de
`public/assets/js/settings-public.js`: sin errores.

### Pruebas automáticas

- `php tests/paneles/settings-tabs.php` → **12/12**.
- `node tests/builder/canvas.test.js` → **59/59** (sin regresiones en el editor).
- `php tests/builder/canvas.php` → **99/99**.
- Comprobaciones directas de `scopeCss()` con comentarios:
  `/* variables */ :root{--x:1}` → `/* variables */ body.public-site{--x:1}`;
  `@media` precedido de comentario conserva la regla y acota `.hero`;
  `h1, /* comentario */ h2` → `body.public-site h1, body.public-site h2`.

### Navegador (Edge headless, sesión local real)

**Pestañas:**

| Ancho | Barra (ancho × alto) | scrollWidth / clientWidth | Reparto |
| --- | --- | --- | --- |
| 1440 px | 1044 × 239 px | 1044 / 1044 | Sistema 4 en una fila; Web 7 en una fila de 138 px cada una |
| 1024 px | 628 × 297 px | 628 / 628 | Sistema 4; Web 4 + 3 |
| 390 px | 332 × 511 px | 332 / 332 | dos columnas por grupo, 11 pestañas visibles |

- Antes, a 1440 px: `scrollWidth` 1340 > `clientWidth` 1044.
- Clic en «CSS personalizado» → activa `tab-css`, único panel visible.
- Clic en «Colores» → activa `tab-colors`.
- Con foco en `tabbtn-css`: `ArrowRight` → `preview` con foco en
  `tabbtn-preview`; `Home` → `general`; `ArrowLeft` desde la primera →
  `preview` (salto circular). `tabIndex` = 0 solo en la activa.

**CSS personalizado (contenido real guardado, sin modificarlo):**

- `GET /public-theme.css` devuelve la regla
  `body.public-site { --color-naranja-oscuro: #C46A00; … --color-verde-oscuro: #1B5E20; … }`
  y ya no contiene `body.public-site :root`.
- Web pública (`/`): `body.className = "public-site"`, la hoja
  `/public-theme.css?v=ebd167182167f769` está cargada,
  `--color-verde-oscuro` computa `#1B5E20` y un elemento `.bg-verde-oscuro`
  computa `background-color: rgb(27, 94, 32)`.
- Builder de la página 1: dentro del iframe, `body.className` contiene
  `public-site`, el `data-bs-theme` es `light`, la misma hoja versionada está
  enlazada y cargada, `--color-verde-oscuro` computa `#1B5E20` y
  `.bg-verde-oscuro` computa `rgb(27, 94, 32)`. El editor sigue con **308
  bloques**, pestaña **Bloques** activa y sin errores de consola.

**Alcance del CSS guardado:** el CSS actual define variables y clases
`.bg-verde-oscuro`, `.hero-section`, `.navbar-principal`, `.footer-principal`,
etc. Las variables ya están disponibles en web y lienzo. Que una clase concreta
pinte un elemento depende de que el marcado use esa clase: la portada actual
usa sus propias clases `.pi-*` y su CSS de página. No se reescribe el CSS del
usuario.

## Fuera de alcance

- No se modifica el contenido guardado ni el CSS personalizado de la base.
- No se cambia el motor de estilos de página de GrapesJS ni su optimizador.
- No se toca `maker.css` ni el diseño de otras pantallas del panel.
