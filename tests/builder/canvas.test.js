/**
 * Prueba del contexto público del lienzo (sin navegador).
 *
 * Comprueba que `grapesjs-shared.js`:
 *   1. Carga la hoja del sistema público y la del tema DESPUÉS de Bootstrap, en
 *      ese orden: si fueran antes, Bootstrap ganaría la cascada.
 *   2. Aplica `data-bs-theme` y el ámbito `public-site` al documento del iframe,
 *      y solo a ese documento.
 *   3. Reaplica el contexto cuando el frame se vuelve a cargar.
 *   4. Monta la vista previa con las mismas hojas y el mismo contexto, en vez de
 *      dos CDN a mano.
 *
 * Uso: node tests/builder/canvas.test.js
 */
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');

const root = path.resolve(__dirname, '..', '..');
const fichero = path.join(root, 'public', 'assets', 'js', 'grapesjs-shared.js');

let failed = 0;
let total = 0;

function check(name, condition, detail) {
    total++;
    if (condition) {
        console.log('  OK    ' + name);
        return;
    }
    failed++;
    console.log('  FALLO ' + name + (detail !== undefined ? ' -> ' + detail : ''));
}

/**
 * Carga EditorKit en un contexto nuevo con el contexto de canvas indicado.
 *
 * @param {object|null} contexto Valor de `window.EDITOR_CANVAS`
 * @returns {object} El `window` del contexto
 */
function cargar(contexto) {
    const sandbox = {
        window: contexto === null ? {} : { EDITOR_CANVAS: contexto },
        document: {
            addEventListener() {},
            querySelector() { return null; },
            querySelectorAll() { return []; },
            createElement() { return {}; },
            body: { appendChild() {} }
        },
        console
    };
    vm.createContext(sandbox);
    vm.runInContext(fs.readFileSync(fichero, 'utf8'), sandbox);

    return sandbox.window;
}

const SITE = 'http://localhost/assets/css/public-site.css?v=123';
const TEMA = 'http://localhost/public-theme.css?v=abc';
const BOOTSTRAP_LOCAL = 'http://localhost/assets/vendor/bootstrap/bootstrap.min.css?v=1';
const ICONOS_LOCAL = 'http://localhost/assets/vendor/bootstrap-icons/bootstrap-icons.min.css?v=1';
const FUENTE = 'http://localhost/assets/vendor/fontes/inter.css?v=1';

console.log('== 1. Hojas del lienzo, en orden de cascada ==');
const w = cargar({
    siteCss: SITE,
    themeCss: TEMA,
    dark: true,
    bodyClass: 'public-site',
    css: { font: FUENTE, bootstrap: BOOTSTRAP_LOCAL, icons: ICONOS_LOCAL }
});
const kit = w.EditorKit;
const hojas = kit.CANVAS_STYLES;

const iBootstrap = hojas.indexOf(BOOTSTRAP_LOCAL);
const iSitio = hojas.indexOf(SITE);
const iTema = hojas.indexOf(TEMA);

check('carga Bootstrap', iBootstrap !== -1, hojas.join(' | '));
check('carga los iconos locales', hojas.indexOf(ICONOS_LOCAL) !== -1, hojas.join(' | '));
check('carga la hoja del sistema público', iSitio !== -1, hojas.join(' | '));
check('carga la hoja del tema configurado', iTema !== -1, hojas.join(' | '));
check('el sistema público va DESPUÉS de Bootstrap', iSitio > iBootstrap, 'bootstrap=' + iBootstrap + ' sitio=' + iSitio);
check('el tema va DESPUÉS del sistema público', iTema > iSitio, 'sitio=' + iSitio + ' tema=' + iTema);
check('usa las hojas locales que manda el servidor',
    hojas.indexOf(BOOTSTRAP_LOCAL) !== -1 && hojas.indexOf(ICONOS_LOCAL) !== -1 && hojas.indexOf(FUENTE) !== -1,
    'no llegó el contexto css del servidor');
check('no hay huecos vacíos en la lista', hojas.every((h) => typeof h === 'string' && h !== ''), hojas.join(' | '));

console.log('\n== 2. Sin contexto no se rompe nada ==');
const sinContexto = cargar(null);
check('EditorKit se define igualmente', typeof sinContexto.EditorKit === 'object' && sinContexto.EditorKit !== null);
check('sin contexto no se inventan hojas de terceros',
    sinContexto.EditorKit.CANVAS_STYLES.length === 0,
    sinContexto.EditorKit.CANVAS_STYLES.join(' | '));
check('sin contexto tampoco se inventan scripts',
    sinContexto.EditorKit.CANVAS_SCRIPTS.length === 0,
    sinContexto.EditorKit.CANVAS_SCRIPTS.join(' | '));
check('el ámbito por defecto es public-site', sinContexto.EditorKit.canvasContext().bodyClass === 'public-site');

console.log('\n== 3. El contexto se aplica al iframe, no al editor ==');
function editorFalso() {
    const clases = new Set();
    const doc = {
        documentElement: {
            atributos: {},
            setAttribute(nombre, valor) { this.atributos[nombre] = valor; }
        },
        body: {
            classList: {
                contains: (c) => clases.has(c),
                add: (c) => { clases.add(c); }
            }
        }
    };
    const manejadores = {};
    const listos = [];
    const editor = {
        Canvas: { getDocument: () => doc },
        on(evento, fn) { (manejadores[evento] = manejadores[evento] || []).push(fn); },
        onReady(fn) { listos.push(fn); },
        manejadores,
        listos,
        documento: doc,
        clases
    };
    return editor;
}

const ed = editorFalso();
kit.attachCanvasContext(ed);
check('pone data-bs-theme=dark en <html>', ed.documento.documentElement.atributos['data-bs-theme'] === 'dark',
    JSON.stringify(ed.documento.documentElement.atributos));
check('añade la clase public-site al <body>', ed.clases.has('public-site'), Array.from(ed.clases).join(','));
check('se engancha a la carga del frame',
    Array.isArray(ed.manejadores['canvas:frame:load']) && ed.manejadores['canvas:frame:load'].length === 1);
check('se engancha al evento load', Array.isArray(ed.manejadores.load) && ed.manejadores.load.length === 1);
check('se engancha a onReady (el iframe puede no existir aún)',
    Array.isArray(ed.listos) && ed.listos.length === 1);

// Un frame nuevo (cambio de dispositivo) pierde los atributos: se reaplican.
ed.documento.documentElement.atributos = {};
ed.clases.clear();
ed.manejadores['canvas:frame:load'][0]();
check('al recargar el frame se reaplica el tema',
    ed.documento.documentElement.atributos['data-bs-theme'] === 'dark');
check('al recargar el frame se reaplica el ámbito', ed.clases.has('public-site'));

// Y también cuando el iframe aparece después del arranque.
ed.documento.documentElement.atributos = {};
ed.clases.clear();
ed.listos[0]();
check('cuando el editor termina de arrancar se aplica igualmente',
    ed.documento.documentElement.atributos['data-bs-theme'] === 'dark' && ed.clases.has('public-site'));

console.log('\n== 4. Tema claro ==');
const claro = cargar({ siteCss: SITE, themeCss: TEMA, dark: false, bodyClass: 'public-site' });
const edClaro = editorFalso();
claro.EditorKit.attachCanvasContext(edClaro);
check('con tema claro pone data-bs-theme=light',
    edClaro.documento.documentElement.atributos['data-bs-theme'] === 'light',
    JSON.stringify(edClaro.documento.documentElement.atributos));
check('el ámbito no cambia con el tema', edClaro.clases.has('public-site'));

console.log('\n== 5. Vista previa con los mismos estilos ==');
const doc = kit.previewDocument({ html: '<section class="hero">Hola</section>', css: '.hero{color:red}', js: 'console.log(1)' });
check('declara el tema en <html>', doc.indexOf('data-bs-theme="dark"') !== -1);
check('usa el ámbito público', doc.indexOf('<body class="public-site">') !== -1);
check('enlaza la hoja del sistema público', doc.indexOf(SITE) !== -1);
check('enlaza la hoja del tema', doc.indexOf(TEMA) !== -1);
check('incluye el CSS de la página', doc.indexOf('<style>.hero{color:red}</style>') !== -1);
check('incluye el HTML de la página', doc.indexOf('<section class="hero">Hola</section>') !== -1);
check('incluye el JS de la página', doc.indexOf('console.log(1)') !== -1);
check('la hoja del sistema va antes del CSS de la página', doc.indexOf(SITE) < doc.indexOf('<style>'));

const vacia = kit.previewDocument({ html: '', css: '', js: '' });
check('sin CSS no imprime <style>', vacia.indexOf('<style>') === -1);
check('sin JS no imprime <script>', vacia.indexOf('<script>') === -1);
check('sin HTML sigue siendo un documento completo', vacia.indexOf('</html>') !== -1);

console.log('\n== 6. Plugins: se pasan como funciones (API de GrapesJS 0.23) ==');

/**
 * Carga EditorKit con los globals de plugin indicados.
 *
 * @param {object} globals Propiedades que se cuelgan de `window`
 * @returns {object} El `window` del contexto
 */
function cargarConGrapesjs(globals) {
    const sandbox = {
        window: Object.assign({
            grapesjs: { version: '0.23.9' }
        }, globals),
        document: {
            addEventListener() {},
            querySelector() { return null; },
            querySelectorAll() { return []; },
            createElement() { return {}; },
            body: { appendChild() {} }
        },
        console: { log() {}, warn() {}, error() {} }
    };
    vm.createContext(sandbox);
    vm.runInContext(fs.readFileSync(fichero, 'utf8'), sandbox);

    return sandbox.window;
}

// Forma real de los bundles: `window[paquete].default` es la función.
const comoBundle = (fn) => ({ default: fn });

const conPlugins = cargarConGrapesjs({
    'gjs-blocks-basic': comoBundle(function () {}),
    'grapesjs-plugin-forms': comoBundle(function () {}),
    'grapesjs-tabs': function () {}                  // también hay bundles que exportan la función suelta
});

const kitPlugins = conPlugins.EditorKit;
check('la lista no incluye el plugin roto de Bootstrap 5',
    kitPlugins.PLUGIN_NAMES.indexOf('grapesjs-blocks-bootstrap5') === -1, kitPlugins.PLUGIN_NAMES.join(','));
check('la lista tiene los seis plugins que sí funcionan', kitPlugins.PLUGIN_NAMES.length === 6, kitPlugins.PLUGIN_NAMES.join(','));

const seleccion = kitPlugins.readyPlugins();
check('devuelve las funciones, no los ids', seleccion.plugins.length === 3 && typeof seleccion.plugins[0] === 'function');
check('descarta los que no están en la página', seleccion.skipped.length === 3, seleccion.skipped.join(','));

// `pluginsOpts` solo funcionaba con ids: las opciones tienen que viajar dentro.
let recibidas = null;
const conOpciones = cargarConGrapesjs({
    'gjs-blocks-basic': comoBundle(function (editor, opts) { recibidas = opts; })
});
conOpciones.EditorKit.readyPlugins().plugins[0]({});
check('el plugin recibe sus opciones', !!recibidas && recibidas.flexGrid === true, JSON.stringify(recibidas));

// La API obsoleta no debe aparecer: GrapesJS 0.23 la avisa por consola.
const fuente = fs.readFileSync(fichero, 'utf8');
check('EditorKit ya no registra plugins por nombre', fuente.indexOf('plugins.add(') === -1);
check('EditorKit no depende de pluginsOpts', fuente.indexOf('pluginsOpts') === -1 || fuente.indexOf('pluginsOpts:') === -1);

console.log('\n== 7. Un plugin que revienta no tumba el editor ==');

const conRoto = cargarConGrapesjs({
    'gjs-blocks-basic': comoBundle(function () { throw new Error('Cannot set property defaults'); })
});
const roto = conRoto.EditorKit.readyPlugins();
check('el plugin roto se entrega igualmente', roto.plugins.length === 1);

let lanzo = false;
try {
    roto.plugins[0]({ BlockManager: { add() {} } });
} catch (err) {
    lanzo = true;
}
check('al ejecutarse, su fallo no se propaga a grapesjs.init', lanzo === false);

console.log('\n== 8. Botones de panel: Bootstrap Icons local y Bloques abierto ==');

// Simula el DOM que necesita enhancePanels: el botón de Bloques del panel de
// vistas. `click()` añade la clase activa, como hace GrapesJS al pulsarlo.
const botonBloques = {
    className: 'gjs-pn-btn fa fa-th-large',
    clicks: 0,
    click() {
        this.clicks++;
        this.className += ' gjs-pn-active';
    }
};
const sandboxPaneles = {
    window: {},
    document: {
        addEventListener() {},
        querySelector(selector) {
            return selector === '.gjs-pn-views .gjs-pn-btn[aria-label="Bloques"]' ? botonBloques : null;
        },
        querySelectorAll() { return []; },
        createElement() { return {}; },
        body: { appendChild() {} }
    },
    console: { log() {}, warn() {}, error() {} }
};
vm.createContext(sandboxPaneles);
vm.runInContext(fs.readFileSync(fichero, 'utf8'), sandboxPaneles);
const kitPaneles = sandboxPaneles.window.EditorKit;

check('enhancePanels está expuesto', typeof kitPaneles.enhancePanels === 'function');
check('hay ocho botones de panel traducidos', kitPaneles.PANEL_BUTTONS.length === 8);
check('el botón de Bloques usa una clase de Bootstrap Icons',
    kitPaneles.PANEL_BUTTONS.some((b) => b.id === 'open-blocks' && b.icono === 'bi-grid-3x3-gap'));

let onReadyLlamado = false;
const botonesCreados = {};
kitPaneles.PANEL_BUTTONS.forEach((def) => {
    botonesCreados[def.panel + ':' + def.id] = {
        attrs: {},
        set(prop, valor) {
            if (prop === 'className') this.cls = valor;
            if (prop === 'attributes') this.attrs = valor;
            return this;
        },
        get(prop) { return prop === 'attributes' ? this.attrs : this.cls; }
    };
});
const editorPanelesFalso = {
    Panels: {
        getButton(panel, id) { return botonesCreados[panel + ':' + id] || null; }
    },
    onReady() { onReadyLlamado = true; }
};

kitPaneles.enhancePanels(editorPanelesFalso);

const botonBloquesModelo = botonesCreados['views:open-blocks'];
check('quita las clases fa y aplica Bootstrap Icons', botonBloquesModelo.cls === 'bi bi-grid-3x3-gap', botonBloquesModelo.cls);
check('pone title y aria-label en español al botón de Bloques',
    botonBloquesModelo.attrs.title === 'Bloques' && botonBloquesModelo.attrs['aria-label'] === 'Bloques');
check('todos los botones traducidos dejan de depender de Font Awesome',
    Object.values(botonesCreados).every((b) => typeof b.cls === 'string' && b.cls.indexOf('bi bi-') === 0));
check('abre el panel de Bloques pulsando su botón una sola vez', botonBloques.clicks === 1, botonBloques.clicks);
check('no necesita onReady si el botón ya existe', onReadyLlamado === false);

kitPaneles.enhancePanels(editorPanelesFalso);
check('volver a llamarlo no cierra el panel ya abierto', botonBloques.clicks === 1, botonBloques.clicks);

let lanzoPaneles = false;
try {
    kitPaneles.enhancePanels({});
    kitPaneles.enhancePanels({ Panels: { getButton() { return null; } } });
} catch (err) {
    lanzoPaneles = true;
}
check('un editor sin Panels o sin botones no rompe la inicialización', lanzoPaneles === false);

console.log('\n== 9. Paneles de GrapesJS: ancho de trabajo, rejilla y campos ==');

const parcialHead = fs.readFileSync(path.join(root, 'views', 'partials', 'editor-assets-head.php'), 'utf8');
const cssEditor = fs.readFileSync(path.join(root, 'public', 'assets', 'css', 'editor-grapesjs.css'), 'utf8');
const cssBloques = fs.readFileSync(path.join(root, 'public', 'assets', 'css', 'blocks-library.css'), 'utf8');

const posBloquesCss = parcialHead.indexOf("css/blocks-library.css");
const posEditorCss = parcialHead.indexOf("css/editor-grapesjs.css");
check('la hoja de paneles se carga después de blocks-library.css', posEditorCss !== -1 && posBloquesCss !== -1 && posBloquesCss < posEditorCss);
check('ya no queda la forzada de una sola columna en el parcial', parcialHead.indexOf('grid-template-columns: 1fr') === -1);
check('el panel usa un ancho de trabajo acotado, no el 15 % por defecto',
    cssEditor.indexOf('--gjs-left-width: clamp(240px, 25vw, 320px)') !== -1);
check('los campos de propiedades pueden encogerse para no salirse del panel',
    cssEditor.indexOf('.gjs-field-wrp') !== -1 && /\.gjs-field-wrp\s*\{[^}]*min-width:\s*0/s.test(cssEditor));
check('los botones de barra son compactos y con foco visible',
    /\.gjs-pn-btn\s*\{[^}]*width:\s*32px/s.test(cssEditor) && cssEditor.indexOf(':focus-visible') !== -1);
check('la rejilla de bloques se adapta al ancho con auto-fill', cssBloques.indexOf('repeat(auto-fill, minmax(84px, 1fr))') !== -1);
check('la hoja de paneles no pide recursos externos', !/url\s*\(\s*['"]?https?:/i.test(cssEditor) && cssEditor.indexOf('@import') === -1);

console.log('\nResultado: ' + total + ' comprobaciones, ' + failed + ' fallos');
if (failed > 0) {
    process.exitCode = 1;
}
