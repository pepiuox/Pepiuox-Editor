# Librerías de terceros servidas desde el propio proyecto

`public/assets/vendor/` guarda copias literales de las librerías que antes se
pedían a un CDN. Motivo: el panel y el editor tienen que funcionar sin internet y
sin depender de que un tercero siga sirviendo una versión concreta. Se sirven con
`asset_versioned()`, así que un cambio de fichero llega al navegador sin pelear
con la caché.

**Estado: ninguna vista del proyecto referencia ya un CDN.** Verificado con un
buscador de URLs sobre `app/`, `config/`, `views/`, `public/` e `index.php`.

| Carpeta | Paquete | Versión | Licencia |
| --- | --- | --- | --- |
| `grapesjs/` | grapesjs y sus plugins | ver `grapesjs/README.md` | BSD-3-Clause / MIT |
| `bootstrap/` | bootstrap | 5.3.9 | MIT |
| `bootstrap-icons/` | bootstrap-icons | 1.13.2 | MIT |
| `codemirror/` | codemirror (rama 5) | 5.65.21 | MIT |
| `chartjs/` | chart.js | 4.6.2 | MIT |
| `fonts/` | Inter · JetBrains Mono (Google Fonts) | variable, subconjuntos latin | OFL |

Se han descargado los ficheros publicados en npm (y en Google Fonts en el caso de
las tipografías), sin modificarlos salvo el CSS de las fuentes, cuyas `url()` se
reescribieron a rutas locales. Las cabeceras de licencia originales siguen dentro
de cada fichero.

## Dónde se usan

- **`bootstrap/`**: el panel (`views/layouts/admin.php`), la web pública
  (`views/public/layout.php`) y el lienzo del editor. El lienzo carga los mismos
  ficheros que la web pública, que es lo que hace que lo que se edita se vea como
  se publica.
- **`bootstrap-icons/`**: panel, web pública y editor. La hoja lleva sus
  tipografías en `fonts/` con rutas relativas: hay que copiar la carpeta entera.
- **`codemirror/`**: pestañas HTML/CSS/PHP/JS del editor de páginas, del de
  plantillas y del editor de componentes.
- **`chartjs/`**: gráficas del panel de analítica y del dashboard de seguridad.
- **`fonts/`**: Inter en el panel, la web pública, el editor y el lienzo;
  JetBrains Mono en el panel y en los editores de código.

## Por qué CodeMirror 5 y no 6

La rama 6 es una reescritura con otra API (módulos, sin `CodeMirror.fromTextArea`).
El editor está escrito contra la API de la 5. Se usa la última 5.x publicada. Si
algún día se migra, este es el punto de partida.

## Por qué Bootstrap 5.3.9 y no la 6

La 6 solo tiene versiones alfa publicadas. Se usa la última **estable**.

## Cómo actualizar

1. Resolver la última versión de cada paquete.
2. Descargar los mismos ficheros, con los mismos nombres y rutas.
3. Comprobar que la cabecera del fichero declara la versión esperada.
4. Pasar las pruebas: `php tests/builder/canvas.php`, `php tests/public-layout/check.php`
   y `node tests/builder/canvas.test.js`.
5. Actualizar esta tabla.

## Lo que NO está aquí, y por qué

- **Font Awesome**: estaba cargado pero no se usaba ninguna clase `fa-*`. Se
  retiró la hoja. GrapesJS pedía por su cuenta Font Awesome 4.7 a cdnjs; se
  desactiva con `cssIcons: ''` en la inicialización.
- **Imágenes y mapas de ejemplo de los bloques** (`placehold.co`,
  `images.unsplash.com`, `openstreetmap.org`, `youtube.com`): son **contenido de
  muestra** que el usuario ve al arrastrar un bloque, no librerías. Traerlas
  obligaría a alojar cientos de imágenes de terceros con sus licencias.
- **Proveedores de analítica** (`googletagmanager.com`, `clarity.ms`,
  `mc.yandex.ru`, `plausible.io`): solo se emiten si el dueño los configura en
  Configuración → Analítica.
