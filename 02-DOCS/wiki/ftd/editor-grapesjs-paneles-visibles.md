---
author: PepiuoX
branch: main
status: done
---
# Editor GrapesJS: componentes y paneles visibles, legibles y funcionales

## Intent

El builder de páginas y el editor de plantillas abrían el lienzo con el contenido,
pero no dejaban ver los objetos de GrapesJS para editar: el panel lateral solo
mostraba «Select an element before using Style Manager» y no había botones
visibles para abrir Bloques, Capas, Estilos ni Propiedades. Después de una
primera corrección, las capturas del usuario mostraron dos defectos más: las
tarjetas de bloque se estiraban como cuadros grandes y los campos de
`Component settings` se recortaban por la derecha.

## Causa raíz (HECHO OBSERVADO)

1. La actualización a GrapesJS **0.23.9** puso `cssIcons: ''` en las tres
   vistas para no cargar Font Awesome desde cdnjs.
2. Los botones que GrapesJS crea en sus paneles son
   `<span class="gjs-pn-btn fa fa-…">`. Comprobado en Edge headless: los ocho
   botones existían, pero sin la hoja de Font Awesome no tenían glifo ni texto.
3. La vista activa por defecto es el gestor de estilos; sin nada seleccionado su
   único contenido es el mensaje vacío. Los comandos `open-blocks`,
   `open-layers`, `open-sm` y `open-tm` sí funcionaban al invocarlos: los 308
   bloques y el árbol de capas se pintaban. El fallo era de presentación y
   acceso, no del motor ni de los bloques.
4. Los bloques ya no usan clases `fa-*` (se migraron a Bootstrap Icons); la
   única dependencia de Font Awesome que quedaba era la de los botones internos
   de GrapesJS.
5. GrapesJS dimensiona su panel lateral con `--gjs-left-width: 15%` y con esa
   misma variable calcula el ancho del lienzo. En el editor de este proyecto
   (que ya tiene sus propias barras laterales) el 15 % daba **195 px a 1920 px**
   y **123 px a 1440 px**. La rejilla de dos columnas de `blocks-library.css`
   dejaba tarjetas de ~45 px; forzarla a una columna sin corregir el ancho
   produjo tarjetas de 169×86 px, los «cuadros grandes» de la captura.
6. Los rasgos (`Id`, `Title`…) usan etiqueta al 30 % y un campo con
   `flex-grow: 1`, pero sin `min-width: 0`: el ancho intrínseco del `<input>`
   empujaba el campo fuera del panel de 195 px. Medido antes del arreglo: fila
   de 195 px con el campo terminando más allá del borde derecho.

## Cambio

- `public/assets/js/grapesjs-shared.js`: `EditorKit.enhancePanels(editor)` y
  tabla `PANEL_BUTTONS`. Cambia la clase `fa fa-…` de cada botón por su
  equivalente Bootstrap Icons local (`bi bi-…`), añade `title` y `aria-label`
  en español y pulsa una sola vez el botón de Bloques para dejar esa vista
  abierta al arrancar. No altera comandos ni listeners de GrapesJS.
- `views/pages/builder.php`, `views/templates/edit.php` y
  `views/settings/footer-builder.php`: llaman a `enhancePanels()` tras
  `grapesjs.init()`, con guardia `typeof` por si hay caché antigua.
- `public/assets/css/editor-grapesjs.css` (nuevo): hoja compartida de los
  paneles nativos, enlazada desde `views/partials/editor-assets-head.php`
  después de GrapesJS y de `blocks-library.css`.
  - `#gjs { --gjs-left-width: clamp(240px, 25vw, 320px); }`: 320 px a 1920 y
    1440; 240 px en pantallas estrechas. El lienzo se recalcula solo porque su
    CSS es `width: calc(100% - var(--gjs-left-width))`.
  - Botones de barra de 32×32 px, icono centrado, hover, activo con acento y
    anillo, `:focus-visible` para teclado.
  - Rasgos: etiqueta `flex: 0 0 32%; min-width: 0`, campo `flex: 1 1 0;
    min-width: 0`, input `width: 100%; min-width: 0`. Campos con fondo y borde
    del tema, foco visible.
  - Gestor de estilos y capas: bordes, aire y tipografía coherentes con el panel.
- `public/assets/css/blocks-library.css`: la rejilla de tarjetas pasa de
  `repeat(2, minmax(0, 1fr))` a `repeat(auto-fill, minmax(84px, 1fr))`. Se
  retira la forzada a una columna que había quedado en el parcial.
- `tests/builder/canvas.test.js`: 17 comprobaciones nuevas (59 en total).

Sin dependencias nuevas, sin Font Awesome y sin peticiones externas.

## Evidencia

Sintaxis: `node --check public/assets/js/grapesjs-shared.js` y `php -l` de las
vistas tocadas, sin errores.

Pruebas automáticas: `node tests/builder/canvas.test.js` → **59/59**;
`php tests/builder/canvas.php` → **99/99**.

### Medición antes / después (Edge headless, builder de la página 1)

| Medida | Antes | Después |
| --- | --- | --- |
| Ancho del panel a 1920 px | 195 px | 320 px |
| Ancho del lienzo a 1920 px | 1105 px | 980 px |
| Botones de barra | cuadros variables | 32×32 px, 8 botones |
| Rejilla de bloques | 1 columna forzada, tarjeta 169×86 px | 3 columnas de 93×86 px |
| Campos de propiedades | desbordaban el panel | inputs de 191 px, borde derecho 1567 < panel 1580 |
| Desbordes en la vista activa | sí | 0 en Bloques, Estilos y Propiedades |

A 1440×900: panel 320 px, lienzo y frame 500 px, 308 bloques en tres columnas de
93×86 px, 0 etiquetas truncadas y 0 desbordes.

### Interacción real a 1920×900

- Builder: pestaña «Bloques» activa al entrar, 308 bloques, ninguna etiqueta
  truncada y ningún elemento fuera del panel.
- Clic real en `Estilos`: gestor visible. Clic real sobre el `h1` del iframe:
  componente seleccionado, **6 sectores / 23 propiedades visibles**, 0 desbordes.
- Clic real en `Capas`: árbol visible (19 filas visibles en el estado probado).
- Clic real en `Propiedades`: dos rasgos del `h1`, inputs de 191 px, ambos
  terminan dentro del panel (1567 ≤ 1580), 0 desbordes.
- Plantilla nueva: 308 bloques; arrastrar el bloque `Text` al lienzo pasa de
  0 a 1 componente (`<div>Insert your text here</div>`, seleccionado).
- Plantilla existente (id 1): panel de 320 px, 308 bloques en tres columnas, sin
  etiquetas truncadas ni desbordes.
- Cero errores de consola y cero excepciones en las páginas verificadas.

Las pruebas interactivas no guardaron cambios en páginas ni plantillas: las
filas de `page_autosave` que generó el builder durante la medición se eliminaron
y las cuatro páginas conservaron su `updated_at` original; las versiones (2) y
las plantillas (15) no cambiaron.

## Fuera de alcance

- No se reincorpora Font Awesome.
- No se sustituyen los paneles nativos de GrapesJS por una interfaz propia.
- No se toca el documento del lienzo ni los estilos públicos: esta hoja solo
  actúa sobre elementos del editor bajo `#gjs`.
