/**
 * grapesjs-shared.js — piezas comunes de los editores visuales.
 *
 * Lo cargan views/pages/builder.php (páginas) y views/templates/edit.php
 * (plantillas) a través de views/partials/editor-assets-body.php. Aquí vive lo
 * que debe comportarse igual en los dos: qué plugins se piden, qué estilos y
 * scripts tiene el lienzo, y cómo se cargan los ficheros de bloques.
 *
 * Sin dependencias: script clásico que expone `window.EditorKit`.
 *
 * @package Assets\Js
 */
window.EditorKit = (function () {
    'use strict';

    // Hojas y scripts que necesita el lienzo, independientes del tema elegido.
    //
    // Las URLs llegan del servidor en `EDITOR_CANVAS`: son locales (los mismos
    // ficheros que publica el sitio), así que el lienzo no depende de ningún CDN.
    // **No hay respaldo remoto a propósito**: si el contexto no llega, el lienzo se
    // queda sin esas hojas (el editor sigue funcionando) en vez de pedirlas a un
    // tercero por su cuenta. Así una instalación sana no hace ni una petición
    // externa, y un fallo del contexto se nota en lugar de esconderse.
    //
    // El orden manda: Bootstrap primero y el sistema visual público después,
    // igual que en el `<head>` de views/public/layout.php.
    var BASE_CANVAS_STYLES = (function () {
        var css = (window.EDITOR_CANVAS && window.EDITOR_CANVAS.css) || {};

        return [css.font, css.bootstrap, css.icons].filter(function (url) {
            return typeof url === 'string' && url !== '';
        });
    })();

    var CANVAS_SCRIPTS = (function () {
        var scripts = (window.EDITOR_CANVAS && window.EDITOR_CANVAS.scripts) || [];

        return Array.isArray(scripts) ? scripts.filter(function (url) {
            return typeof url === 'string' && url !== '';
        }) : [];
    })();

    /**
     * Contexto del sitio público, tal como lo dejó `editor-assets-body.php`.
     *
     * @returns {{siteCss: string, themeCss: string, dark: boolean, bodyClass: string}}
     */
    function canvasContext() {
        var ctx = window.EDITOR_CANVAS || {};

        return {
            siteCss: typeof ctx.siteCss === 'string' ? ctx.siteCss : '',
            themeCss: typeof ctx.themeCss === 'string' ? ctx.themeCss : '',
            dark: ctx.dark === true,
            bodyClass: typeof ctx.bodyClass === 'string' && ctx.bodyClass !== ''
                ? ctx.bodyClass
                : 'public-site'
        };
    }

    /**
     * Hojas que debe cargar el iframe del lienzo, en orden de cascada.
     *
     * A Bootstrap le siguen la hoja del sistema público y la del tema
     * configurado (`/public-theme.css`). Sin ellas el lienzo pinta en claro y sin
     * colores de marca, mientras el sitio publicado pinta con su tema: lo que se
     * edita no se parece a lo que se publica.
     *
     * @returns {string[]} URLs en orden de carga
     */
    function canvasStyles() {
        var ctx = canvasContext();
        var hojas = BASE_CANVAS_STYLES.slice();

        if (ctx.siteCss) {
            hojas.push(ctx.siteCss);
        }
        if (ctx.themeCss) {
            hojas.push(ctx.themeCss);
        }

        return hojas;
    }

    var CANVAS_STYLES = canvasStyles();

    /**
     * Aplica al documento del iframe el contexto del sitio público.
     *
     * Son dos cosas y las dos hacen falta:
     *  - `data-bs-theme` en `<html>`: Bootstrap 5.3 pinta sus variables en claro
     *    u oscuro según este atributo. El sitio publicado lo pone desde
     *    `PublicThemeService::isDark()`.
     *  - `public-site` en `<body>`: toda la hoja `/public-theme.css` cuelga de ese
     *    ámbito a propósito, para no poder alcanzar nunca al panel ni al editor.
     *
     * Nada de esto toca el documento del editor: solo el del iframe, así que el
     * cromo del builder y el panel siguen con `maker.css`.
     *
     * @param {object} editor Instancia de GrapesJS ya creada
     * @returns {void}
     */
    function applyCanvasContext(editor) {
        if (!editor || !editor.Canvas) {
            return;
        }

        var ctx = canvasContext();

        try {
            var doc = editor.Canvas.getDocument ? editor.Canvas.getDocument() : null;
            if (!doc || !doc.documentElement) {
                return;
            }

            doc.documentElement.setAttribute('data-bs-theme', ctx.dark ? 'dark' : 'light');

            var body = doc.body || null;
            if (body && body.classList && !body.classList.contains(ctx.bodyClass)) {
                body.classList.add(ctx.bodyClass);
            }
        } catch (err) {
            console.warn('[EditorKit] No se pudo aplicar el contexto público al lienzo:', err);
        }
    }

    /**
     * Deja el lienzo con el contexto público y lo reaplica cuando el iframe se
     * vuelve a cargar (cambio de dispositivo, recarga del canvas, proyecto nuevo).
     *
     * @param {object} editor Instancia de GrapesJS ya creada
     * @returns {void}
     */
    function attachCanvasContext(editor) {
        if (!editor || typeof editor.on !== 'function') {
            return;
        }

        applyCanvasContext(editor);

        // El iframe puede no existir todavía cuando el editor acaba de arrancar:
        // `onReady` es la garantía, y los eventos cubren las recargas posteriores
        // (cambio de dispositivo y reconstrucción del frame).
        if (typeof editor.onReady === 'function') {
            editor.onReady(function () {
                applyCanvasContext(editor);
            });
        }

        ['load', 'canvas:frame:load', 'canvas:frame:render'].forEach(function (evento) {
            editor.on(evento, function () {
                applyCanvasContext(editor);
            });
        });
    }

    /**
     * Botones propios de los paneles de GrapesJS y el icono local que los pinta.
     *
     * GrapesJS crea sus botones con clases `fa fa-*` y espera que la hoja de
     * Font Awesome las pinte. Aquí se carga `cssIcons: ''` para no pedir nada a
     * un CDN, así que sin esta traducción los botones quedaban como `<span>`
     * vacíos: el panel de Bloques, Capas, Estilos y Propiedades existía y
     * funcionaba, pero no había forma visible de abrirlo. La aplicación ya usa
     * Bootstrap Icons en local, de modo que se reutiliza esa misma fuente.
     *
     * @type {Array<{panel: string, id: string, icono: string, titulo: string}>}
     */
    var PANEL_BUTTONS = [
        { panel: 'views', id: 'open-blocks', icono: 'bi-grid-3x3-gap', titulo: 'Bloques' },
        { panel: 'views', id: 'open-layers', icono: 'bi-layers', titulo: 'Capas' },
        { panel: 'views', id: 'open-sm', icono: 'bi-palette', titulo: 'Estilos' },
        { panel: 'views', id: 'open-tm', icono: 'bi-sliders', titulo: 'Propiedades' },
        { panel: 'options', id: 'sw-visibility', icono: 'bi-eye', titulo: 'Contorno de componentes' },
        { panel: 'options', id: 'preview', icono: 'bi-play-circle', titulo: 'Vista previa' },
        { panel: 'options', id: 'fullscreen', icono: 'bi-arrows-fullscreen', titulo: 'Pantalla completa' },
        { panel: 'options', id: 'export-template', icono: 'bi-code-slash', titulo: 'Exportar HTML' }
    ];

    /**
     * Traduce los botones de los paneles de GrapesJS a Bootstrap Icons locales
     * y deja abierto el panel de Bloques al arrancar.
     *
     * Los iconos de GrapesJS son `<span class="fa fa-…">`. Sin la hoja de Font
     * Awesome (que aquí no se carga) no tienen ni glifo ni texto accesible. Se
     * sustituye la clase por la de Bootstrap Icons y se añaden `title` y
     * `aria-label` en español; el comando asociado a cada botón no cambia.
     *
     * El panel de Bloques se abre pulsando su propio botón, igual que haría la
     * persona usuaria: así se activa la pestaña y se ocultan las demás vistas.
     * Nunca se pulsa dos veces, para no cerrarlo.
     *
     * @param {object} editor Instancia de GrapesJS ya inicializada
     * @returns {void}
     */
    function enhancePanels(editor) {
        if (!editor || !editor.Panels || typeof editor.Panels.getButton !== 'function') {
            return;
        }

        PANEL_BUTTONS.forEach(function (definicion) {
            var boton = editor.Panels.getButton(definicion.panel, definicion.id);

            if (!boton || typeof boton.set !== 'function') {
                return;
            }

            boton.set('className', 'bi ' + definicion.icono);

            var atributos = Object.assign({}, boton.get('attributes') || {});
            atributos.title = definicion.titulo;
            atributos['aria-label'] = definicion.titulo;
            boton.set('attributes', atributos);
        });

        var abrirBloques = function () {
            var boton = document.querySelector('.gjs-pn-views .gjs-pn-btn[aria-label="Bloques"]');

            if (!boton || (boton.className || '').indexOf('gjs-pn-active') !== -1) {
                return false;
            }

            boton.click();

            return true;
        };

        if (!abrirBloques() && typeof editor.onReady === 'function') {
            editor.onReady(abrirBloques);
        }
    }

    /**
     * Escapa un valor para meterlo entre comillas dobles en un atributo.
     *
     * @param {string} valor Texto a escapar
     * @returns {string}
     */
    function escapeAttr(valor) {
        return String(valor)
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;');
    }

    /**
     * Documento completo para la vista previa, con los mismos estilos que el sitio.
     *
     * La vista previa del builder montaba su propio `<head>` con dos CDN a mano:
     * ni tema, ni sistema visual, ni `data-bs-theme`. Resultado: previsualizar y
     * publicar daban dos páginas distintas. Esto usa exactamente las hojas del
     * lienzo.
     *
     * @param {{html?: string, css?: string, js?: string}} partes Contenido de la página
     * @returns {string} Documento HTML completo
     */
    function previewDocument(partes) {
        var ctx = canvasContext();
        var datos = partes || {};

        var hojas = canvasStyles().map(function (href) {
            return '<link rel="stylesheet" href="' + escapeAttr(href) + '">';
        }).join('');

        var css = datos.css ? '<style>' + String(datos.css) + '</style>' : '';
        var js = datos.js ? '<script>' + String(datos.js) + '<\/script>' : '';

        return '<!DOCTYPE html><html lang="es" data-bs-theme="' + (ctx.dark ? 'dark' : 'light') + '">'
            + '<head><meta charset="utf-8">'
            + '<meta name="viewport" content="width=device-width, initial-scale=1">'
            + hojas + css
            + '</head><body class="' + escapeAttr(ctx.bodyClass) + '">'
            + (datos.html || '') + js
            + '</body></html>';
    }

    // Plugins solicitados. Se filtran contra el registro real antes de inicializar
    // (ver readyPlugins): un nombre inexistente hacía que grapesjs.init() lanzara
    // «Plugin not found» y el editor entero se quedara en blanco.
    var PLUGIN_NAMES = [
        'gjs-blocks-basic',
        'grapesjs-plugin-forms',
        'grapesjs-tabs',
        'grapesjs-custom-code',
        'grapesjs-touch',
        'grapesjs-plugin-export'
    ];

    /**
     * Nombre global que publica cada bundle UMD, indexado por id de plugin.
     *
     * Los paquetes de GrapesJS **no se autorregistran**: un build UMD expone su
     * función en `window[<paquete>].default` y espera que la pases tú. Con
     * `plugins: ['gjs-blocks-basic', …]` GrapesJS no encontraba ninguno y esos
     * bloques (formularios, pestañas, exportar) desaparecían del panel sin ningún
     * error: la lista se descartaba en silencio.
     *
     * Se comprobó midiendo: los bundles cargan bien y ninguno contiene una
     * llamada al registro por nombre.
     *
     * **`grapesjs-blocks-bootstrap5` no está y no debe volver**: sus tres
     * versiones publicadas (0.2.26, 0.2.29 y 0.2.31) lanzan «Cannot set property
     * defaults of #<o> which has only a getter» al inicializarse con GrapesJS
     * 0.21.10, después de registrar un único bloque (`bs-image`). Es un paquete
     * deprecado y roto. Los bloques de Bootstrap 5 los aporta la biblioteca del
     * proyecto (`public/assets/js/blocks/*.js`, más de 290 bloques).
     *
     * @type {Object<string, string>}
     */
    var PLUGIN_SOURCES = {
        'gjs-blocks-basic': 'gjs-blocks-basic',
        'grapesjs-plugin-forms': 'grapesjs-plugin-forms',
        'grapesjs-tabs': 'grapesjs-tabs',
        'grapesjs-custom-code': 'grapesjs-custom-code',
        'grapesjs-touch': 'grapesjs-touch',
        'grapesjs-plugin-export': 'grapesjs-plugin-export'
    };

    // Opciones por plugin. Las claves son los nombres reales de plugin.
    var PLUGINS_OPTS = {
        'gjs-blocks-basic': {
            flexGrid: true,
            blocks: ['column1', 'column2', 'column3', 'column3-7', 'text', 'link', 'image', 'video', 'map']
        },
        'grapesjs-plugin-forms': {
            blocks: ['form', 'input', 'textarea', 'select', 'button', 'label', 'checkbox', 'radio']
        },
        'grapesjs-tabs': {
            tabsBlock: { category: 'Extra' }
        },
        'grapesjs-custom-code': {
            blockLabel: 'Código Personalizado',
            blockCategory: 'Avanzado',
            label: 'Código',
            placeholder: 'Pega tu código HTML/CSS/JS aquí'
        },
        'grapesjs-plugin-export': {
            command: 'export-template',
            root: '#gjs',
            label: 'Exportar',
            modalTitle: 'Exportar HTML'
        }
    };

    /**
     * Función de plugin que publica el bundle de un id, si está disponible.
     *
     * Los bundles UMD exportan la función de dos formas según la versión:
     * directamente (`window.x === function`) o como `default` de un objeto.
     *
     * @param {string} id Id de plugin
     * @returns {function|null}
     */
    function pluginFunction(id) {        var nombre = PLUGIN_SOURCES[id];
        var global = nombre ? window[nombre] : null;

        if (!global) {
            return null;
        }
        if (typeof global === 'function') {
            return global;
        }
        return typeof global.default === 'function' ? global.default : null;
    }

    /**
     * Envuelve un plugin para que un fallo suyo no tumbe la inicialización.
     *
     * `grapesjs.init()` ejecuta cada plugin; si uno lanza, el editor entero se
     * queda sin arrancar (y sin bloques). Con esta guardia el plugin falla solo y
     * el motivo queda en la consola.
     *
     * @param {string}   id   Id del plugin
     * @param {function} fn   Función original
     * @param {object}   opts Opciones que recibe el plugin
     * @returns {function}
     */
    function guardedPlugin(id, fn, opts) {
        return function (editor) {
            try {
                return fn(editor, opts || {});
            } catch (err) {
                console.error('[EditorKit] El plugin «' + id + '» falló al inicializarse: ' + err.message);
                return undefined;
            }
        };
    }

    /**
     * Plugins listos para `grapesjs.init({ plugins: [...] })`.
     *
     * GrapesJS 0.23 **retiró** el registro por nombre: esa API está obsoleta y
     * avisa por consola. La forma vigente es pasar las funciones.
     * Como los options de `pluginsOpts` solo funcionaban con ids, aquí viajan
     * dentro de cada envoltura: el plugin recibe sus opciones igual que antes.
     *
     * Cada plugin va envuelto: si uno revienta al inicializarse (como hacía
     * `grapesjs-blocks-bootstrap5`), se pierde ese plugin y nada más.
     *
     * @returns {{plugins: function[], skipped: string[]}}
     */
    function readyPlugins() {
        var plugins = [];
        var skipped = [];

        PLUGIN_NAMES.forEach(function (id) {
            var fn = pluginFunction(id);

            if (!fn) {
                skipped.push(id);
                return;
            }

            plugins.push(guardedPlugin(id, fn, PLUGINS_OPTS[id]));
        });

        return { plugins: plugins, skipped: skipped };
    }

    /**
     * Token CSRF de la página.
     *
     * Llega en `EDITOR_CANVAS.csrf` (lo emite `editor-assets-body.php`). Si no
     * estuviera, se busca el campo oculto que imprimen los formularios.
     *
     * @returns {string}
     */
    function csrfToken() {
        var ctx = window.EDITOR_CANVAS || {};

        if (typeof ctx.csrf === 'string' && ctx.csrf !== '') {
            return ctx.csrf;
        }

        var campo = document.querySelector('input[name="_csrf_token"]');

        return campo && typeof campo.value === 'string' ? campo.value : '';
    }

    /**
     * Sube imágenes al servidor y las añade al gestor de activos del editor.
     *
     * Existe porque el gestor de GrapesJS sube por su cuenta, sin el token CSRF:
     * el servidor lo rechaza (y debe rechazarlo). Aquí se compone el `FormData`
     * con `files[]` y `_csrf_token`, se validan tamaño y tipo en cliente —el
     * servidor vuelve a validarlos— y se avisa por el canal que indique quien
     * llama, sin acoplarse a un `toast` concreto.
     *
     * @param {Event}  evento             Evento de arrastre o de selección de ficheros
     * @param {object} opciones
     * @param {object} opciones.editor    Instancia de GrapesJS (para el AssetManager)
     * @param {string} opciones.url       Endpoint que recibe la subida
     * @param {string} [opciones.csrf]    Token; por defecto el de la página
     * @param {number} [opciones.maxBytes] Tope por archivo (5 MB por defecto)
     * @param {function} [opciones.onWarning] Cómo avisar al usuario
     * @param {function} [opciones.onDone]   Se llama con los activos añadidos
     * @returns {void}
     */
    function uploadAssets(evento, opciones) {
        var opts = opciones || {};
        var files = evento && evento.dataTransfer
            ? evento.dataTransfer.files
            : (evento && evento.target ? evento.target.files : null);

        if (!files || !files.length || !opts.url) {
            return;
        }

        var avisar = typeof opts.onWarning === 'function' ? opts.onWarning : function (msg) { console.warn(msg); };
        var tope = typeof opts.maxBytes === 'number' ? opts.maxBytes : 5 * 1024 * 1024;
        var formData = new FormData();
        var validos = 0;
        var i;

        for (i = 0; i < files.length; i++) {
            if (files[i].size > tope) {
                avisar('Archivo demasiado grande: ' + files[i].name);
                continue;
            }
            if (files[i].type && files[i].type.indexOf('image/') !== 0) {
                avisar('Solo imágenes: ' + files[i].name);
                continue;
            }
            formData.append('files[]', files[i]);
            validos++;
        }

        if (validos === 0) {
            return;
        }

        var token = opts.csrf || csrfToken();
        if (token !== '') {
            formData.append('_csrf_token', token);
        }

        fetch(opts.url, {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
            .then(function (r) {
                if (!r.ok) {
                    throw new Error('El servidor respondió ' + r.status);
                }
                return r.json();
            })
            .then(function (resultado) {
                var activos = resultado && Array.isArray(resultado.data) ? resultado.data : [];

                if (!resultado || resultado.success !== true || activos.length === 0) {
                    avisar('No se pudo subir: ' + ((resultado && resultado.message) || 'respuesta inesperada'));
                    return;
                }

                activos.forEach(function (asset) {
                    if (opts.editor && opts.editor.AssetManager) {
                        opts.editor.AssetManager.add({
                            src: asset.src,
                            name: asset.name,
                            type: 'image',
                            width: asset.width,
                            height: asset.height
                        });
                    }
                });

                if (typeof opts.onDone === 'function') {
                    opts.onDone(activos);
                }
            })
            .catch(function (err) {
                avisar('Error al subir: ' + err.message);
            });
    }

    /**
     * Inyecta los ficheros de bloques en orden, uno detrás de otro.
     *
     * En serie y no en paralelo: el orden decide quién gana cuando dos ficheros
     * registran el mismo id de bloque. Un fichero que falle no detiene al resto.
     *
     * @param {string[]} urls     URLs de los ficheros, en orden
     * @param {object}   editor   Instancia de GrapesJS ya creada (los ficheros
     *                            registran con editor.BlockManager)
     * @param {function} [onDone] Se llama al terminar (con el número de ficheros)
     * @returns {void}
     */
    function loadBlockScripts(urls, editor, onDone) {
        if (!editor || !urls || !urls.length) {
            if (typeof onDone === 'function') onDone(0);
            return;
        }

        // La biblioteca se engancha ANTES de registrar los bloques: así cada
        // bloque recibe su categoría canónica en el mismo instante en que se
        // añade, antes de que el panel lo pinte. Si el fichero no está cargado,
        // se sigue igual (los bloques funcionan con su categoría original), pero
        // se avisa: un fallo silencioso aquí se confunde con «todo bien» y deja el
        // panel con categorías duplicadas.
        if (window.BlocksLibrary && typeof window.BlocksLibrary.install === 'function') {
            try {
                window.BlocksLibrary.install(editor);
            } catch (err) {
                console.warn('[EditorKit] La biblioteca de bloques no se pudo enganchar:', err);
            }
        } else {
            console.warn('[EditorKit] blocks-library.js no está cargado: las categorías no se ' +
                'agruparán y el panel puede mostrar grupos repetidos. Revisa el <script> del parcial.');
        }

        var loadNext = function (index) {
            if (index >= urls.length) {
                console.log('✅ Bloques cargados: ' + urls.length + ' fichero(s)');
                if (typeof onDone === 'function') onDone(urls.length);
                return;
            }
            var script = document.createElement('script');
            script.src = urls[index];
            script.onload = function () { loadNext(index + 1); };
            script.onerror = function () {
                console.error('✗ No se pudo cargar el fichero de bloques: ' + urls[index]);
                loadNext(index + 1);
            };
            document.body.appendChild(script);
        };

        loadNext(0);
    }

    return {
        CANVAS_STYLES: CANVAS_STYLES,
        CANVAS_SCRIPTS: CANVAS_SCRIPTS,
        PLUGIN_NAMES: PLUGIN_NAMES,
        PLUGINS_OPTS: PLUGINS_OPTS,
        readyPlugins: readyPlugins,
        csrfToken: csrfToken,
        uploadAssets: uploadAssets,
        loadBlockScripts: loadBlockScripts,
        canvasContext: canvasContext,
        canvasStyles: canvasStyles,
        applyCanvasContext: applyCanvasContext,
        attachCanvasContext: attachCanvasContext,
        PANEL_BUTTONS: PANEL_BUTTONS,
        enhancePanels: enhancePanels,
        previewDocument: previewDocument
    };
})();
