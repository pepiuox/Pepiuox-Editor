# GrapesJS y sus plugins, servidos desde el propio proyecto

Estos ficheros son copias literales de los paquetes publicados en npm, servidas
desde `public/assets/vendor/grapesjs/` en lugar de pedirlas a un CDN. Motivo: el
editor dejaba de funcionar sin internet y, si el CDN cambia o falla, el builder se
queda sin arrancar. Aquí no hay red de por medio.

- Versión del núcleo: **grapesjs 0.23.9** (`dist/grapes.min.js`, `dist/css/grapes.min.css`).
- Plugins, cada uno en su última versión publicada en el momento de la descarga.

| Fichero local | Paquete | Versión | Origen |
| --- | --- | --- | --- |
| `grapes.min.js` | grapesjs | 0.23.9 | `npm/grapesjs@0.23.9/dist/grapes.min.js` |
| `grapes.min.css` | grapesjs | 0.23.9 | `npm/grapesjs@0.23.9/dist/css/grapes.min.css` |
| `blocks-basic.js` | grapesjs-blocks-basic | 1.0.2 | `npm/grapesjs-blocks-basic@1.0.2/dist/index.js` |
| `plugin-forms.js` | grapesjs-plugin-forms | 2.0.6 | `npm/grapesjs-plugin-forms@2.0.6/dist/index.js` |
| `tabs.min.js` | grapesjs-tabs | 1.0.6 | `npm/grapesjs-tabs@1.0.6/dist/grapesjs-tabs.min.js` |
| `custom-code.js` | grapesjs-custom-code | 1.0.2 | `npm/grapesjs-custom-code@1.0.2/dist/index.js` |
| `touch.min.js` | grapesjs-touch | 0.1.1 | `npm/grapesjs-touch@0.1.1/dist/grapesjs-touch.min.js` |
| `plugin-export.js` | grapesjs-plugin-export | 1.0.12 | `npm/grapesjs-plugin-export@1.0.12/dist/index.js` |

Todos los ficheros son builds **UMD**: se cargan con `<script src>` normal y se
cuelgan de `window[<paquete>]`. Ninguno se autorregistra en GrapesJS; `EditorKit`
lee ese global y lo registra con `grapesjs.plugins.add()` antes de inicializar.

## Licencias

GrapesJS es **BSD-3-Clause**; los plugins publican licencias BSD o MIT. Las
cabeceras originales de cada bundle se conservan intactas dentro de cada fichero.
No se ha modificado ni una línea de su código.

## Cómo actualizar

1. Resolver la última versión publicada de cada paquete.
2. Descargar los ficheros de la tabla anterior (mismos nombres).
3. Comprobar la cabecera del bundle: `/*! <paquete> - <versión> */`.
4. Pasar las pruebas: `node tests/builder/canvas.test.js` y
   `php tests/builder/canvas.php`.
5. Actualizar esta tabla.

`EditorKit` pide estos ficheros con `?v=<fecha del archivo>` (`asset_versioned()`),
así que una actualización llega al navegador sin pelear con la caché.

## Pendiente de este cambio

CodeMirror, Bootstrap del lienzo y las fuentes siguen viniendo de CDN. El lienzo
carga el mismo Bootstrap que publica el sitio (`views/public/layout.php`), así que
moverlo a local afecta también a la web pública y es una decisión aparte.
