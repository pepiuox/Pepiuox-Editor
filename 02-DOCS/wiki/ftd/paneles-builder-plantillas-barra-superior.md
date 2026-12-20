---
author: PepiuoX
branch: main
status: done
---
# Builder y plantillas: paneles cerrados al entrar y botones con nombre en la barra

## Intent

Al abrir el builder o el editor de plantillas, los paneles laterales de
Herramientas, Configuración, SEO y Comentarios aparecían desplegados y restaban
espacio al lienzo. Se pide que arranquen cerrados y que cada uno se abra solo al
pulsar un botón con el nombre del panel, situado a la izquierda de «Recargar
assets» + «Preview» en el builder, y a la izquierda de «Versiones» en
plantillas.

## Lo que había (HECHO OBSERVADO)

- `views/pages/builder.php`: `leftSidebarOpen = true`, `rightPanelOpen = true`;
  `<aside id="builderLeft">` y `<aside id="rightPanel">` sin `collapsed`.
  Había un botón icono `.btn-toggle-left` junto al título y otro icono junto a
  Guardar; no tenían nombre visible.
- `views/templates/edit.php`: `leftOpen = true`, `rightOpen = true`; mismos
  asides abiertos y botones icono `#toggleLeft` / `#toggleRight`.
- En el builder, SEO era un bloque al final de la pestaña Configuración, no un
  panel que se pudiera abrir por separado.

## Cambio

### Builder (`views/pages/builder.php`)

- Los asides nacen con `class="… collapsed"`, `aria-hidden="true"` e `inert`.
- Estado inicial: `leftSidebarOpen = false`, `rightPanelOpen = false`,
  `currentRightTab = 'config'`.
- Nuevo grupo `.topbar-panels` dentro de `.topbar-right`, antes del botón de
  recargar assets y de Preview, con cuatro botones `panel-toggle` que llevan
  icono + `<span class="btn-label">`:
  - **Herramientas** (`data-panel-toggle="tools"`, `aria-controls="builderLeft"`).
  - **Configuración** (`config`, `aria-controls="rightPanel"`).
  - **SEO** (`seo`, `aria-controls="rightPanel"`).
  - **Comentarios** (`comments`, `aria-controls="rightPanel"`).
- Se retiran los dos botones icono sueltos; la X del panel derecho sigue
  cerrando.
- Panel derecho con tres pestañas y tres paneles:
  `Configuración | SEO | Comentarios`. Los campos `seoTitle` y
  `seoDescription` se mueven intactos a `data-right-pane="seo"`; `savePage()`
  los sigue leyendo por id.
- `syncPanelButtons()` pinta `.active` y `aria-expanded` según
  `leftSidebarOpen` / `rightPanelOpen` + `currentRightTab`.
- `toggleLeftSidebar(force)` y `toggleRightPanel(tab)` aplican `collapsed`,
  `aria-hidden`, `inert` y refrescan Canvas/CodeMirror a los 300 ms.
  `toggleRightPanel('seo')` abre en SEO si está cerrado, cambia de pestaña si
  estaba en otra y cierra si ya estaba abierto en esa misma pestaña.
- `switchRightTab(tab)` valida el destino, sincroniza pestañas, paneles,
  `aria-selected`, `hidden` y el título; los botones superiores reflejan la
  pestaña activa.
- Escape sigue cerrando el panel derecho cuando está abierto; la X usa
  `toggleRightPanel()` sin argumento y cierra.
- `bindEvents()` llama a `syncPanelButtons()` al arrancar.

### Plantillas (`views/templates/edit.php`)

- Mismos asides con `collapsed`, `aria-hidden="true"` e `inert`; estado inicial
  `leftOpen = false`, `rightOpen = false`.
- Grupo `.topbar-panels` dentro de `.topbar-right`, antes de «Versiones», con
  **Herramientas** (`#toggleLeft`, `data-panel-toggle="tools"`) y
  **Configuración** (`#toggleRight`, `data-panel-toggle="config"`), ambos con
  texto visible.
- Se retiran los iconos sueltos de la cabecera.
- `syncPanelButtons()`, `setTemplatePanelOpen(kind, open)` y
  `toggleTemplatePanel(kind)` aplican el estado, `inert`, `aria-hidden` y
  refrescan el editor. La X (`#closeRight`) llama a
  `setTemplatePanelOpen('config', false)`.

### Estilos (en el `<style>` de cada vista)

- `.topbar-panels`: grupo con separador derecho.
- `.btn-builder.panel-toggle`: botón compacto con icono y nombre.
- `.panel-toggle.active`: fondo y borde de acento; `:focus-visible` con
  contorno de 2 px.
- A ≤1200 px se oculta el estado central y se reducen gaps; a ≤768 px los
  botones de panel conservan `btn-label` visible y la barra admite desplazamiento
  horizontal.

### Pruebas

- `tests/paneles/editor-panels.php` (nuevo): 23 comprobaciones estáticas de
  estado inicial, botones, orden, pestañas SEO y helpers de ambos editores.

## Evidencia

### Sintaxis y suites

- `php -l views/pages/builder.php`, `php -l views/templates/edit.php`,
  `php -l tests/paneles/editor-panels.php`: sin errores.
- `php tests/paneles/editor-panels.php` → **23/23**.
- `node tests/builder/canvas.test.js` → **59/59**.
- `php tests/builder/canvas.php` → **99/99**.
- `php tests/paneles/settings-tabs.php` → **12/12**.

### Edge headless 1440×900

**Builder, estado inicial:**

- `builderLeft` y `rightPanel`: ancho 0, `class` contiene `collapsed`,
  `inert = true`, `aria-hidden="true"`.
- Botones visibles y con texto: Herramientas (134×35), Configuración
  (138×35), SEO (73×35), Comentarios (129×35); todos `aria-expanded="false"`.
- Orden en `.topbar-right`: `PANELS[Herramientas | Configuración | SEO |
  Comentarios] → Recargar assets → previewBtn → saveBtn → user-chip-mini`.
- `#gjs` ocupa 1440 px; GrapesJS sigue con 308 bloques y la pestaña Bloques.

**Builder, interacción (clic en cada botón):**

| Acción | Panel izquierdo | Panel derecho | Botón activo | Pestaña / título |
| --- | --- | --- | --- | --- |
| Inicio | 0 | 0 | ninguno | config / Configuración |
| Herramientas | 280, `inert=false` | 0 | tools | config / Configuración |
| Configuración | 280 | 340, `inert=false` | tools, config | config / Configuración |
| SEO | 280 | 340 | tools, seo | seo / SEO, campos visibles |
| Comentarios | 280 | 340 | tools, comments | comments / Comentarios |
| Comentarios otra vez | 280 | 0, `inert=true` | tools | comments (oculto) |
| Herramientas otra vez | 0, `inert=true` | 0 | ninguno | — |

- En SEO, las tres pestañas miden 122 + 104 + 114 px dentro de 339 px
  (`scrollWidth` 339 = `clientWidth` 339), el título es «SEO» y el campo
  `seoTitle` mide 307 px.
- Cero errores de consola o excepciones durante la interacción.

**Plantillas, 1440×900:**

- Inicio: ambos paneles a 0 px e inertes; 308 bloques; pestaña Bloques.
- Orden: `PANELS[Herramientas | Configuración] → Versiones de la plantilla →
  saveBtn → user-chip-mini`.
- Herramientas abre a 280 px; Configuración abre a 340 px; pulsar Configuración
  de nuevo la cierra a 0; la X mantiene cerrado; Herramientas se cierra a 0.
  `aria-expanded` acompaña cada estado. Cero errores de consola.

**Otros anchos:** builder a 1024×800: `documentScrollW` 1024, `.topbar-right`
de 817 px termina en 1008 y los cuatro botones siguen visibles. Plantillas a
1920×900: sin desbordes, mismo orden.

### Base de datos

Las pruebas no guardaron páginas ni plantillas. Las filas de `page_autosave`
creadas por la apertura del builder durante la medición se eliminaron; las
cuatro páginas conservan su `updated_at`, y versiones (2) y plantillas (15) no
cambiaron.

## Fuera de alcance

- No se cambia la lógica de guardado, autoguardado, versiones ni el motor
  GrapesJS.
- No se modifica el panel de propiedades nativo de GrapesJS (Bloques, Capas,
  Estilos, Propiedades), que sigue dentro del lienzo y se abre con sus iconos.
- No se reescribe el gestor de comentarios ni su API.
