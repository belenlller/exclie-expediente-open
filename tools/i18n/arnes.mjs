// Arnés de las pruebas del idioma de la interfaz: compila la plantilla de un .vue real con o sin la transformación de
// textos (resources/js/i18n/interfaz/compilar/plantilla.js) y la pinta con el renderizador de servidor de Vue.
//
// No ejecuta el <script> del componente. En su lugar todo nombre de la plantilla vale un «comodín» estable (se puede
// llamar, recorrer y convertir en texto, y siempre da lo mismo), los componentes son cajas que pintan sus props y todas
// sus ranuras, y se quitan v-if/v-else/v-show para pintar todas las ramas. Así se comparan dos compilaciones de la
// misma plantilla con exactamente las mismas entradas: lo único que puede cambiar la salida es la transformación.
//
// Dos ajustes para pintar más de la plantilla:
//   - Ramas de las expresiones. Un comodín siempre es verdadero, así que `a ? 'X' : 'Y'` pintaba solo 'X' y `a || 'Y'`
//     nunca 'Y'. La plantilla se pinta dos veces: una con cada condición verdadera y otra con cada condición falsa
//     (`__rama()` sustituye a la condición de cada ?: y a la izquierda de cada || y ??). Las dos compilaciones que se
//     comparan llevan el mismo cambio, así que la comparación sigue siendo justa.
//   - `v-html` con un comodín desbordaba la pila del renderizador (recorría el comodín como si fuera una lista sin fin):
//     el contenido de `innerHTML` se convierte en texto antes de pintarlo.
// Además, `constantesDe()` lee las constantes literales del <script> (`const etiqueta = 'Región'`) para pintarlas con
// su valor en vez de un comodín: así se puede comparar una plantilla donde un literal pasó a una constante.
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { transformSync } from 'esbuild';
import * as Vue from 'vue';
import { parse, compileTemplate, babelParse, MagicString } from 'vue/compiler-sfc';
import { renderToString } from 'vue/server-renderer';
import { crearTransformador } from '../../resources/js/i18n/interfaz/compilar/plantilla.js';
import TrFrase from '../../resources/js/i18n/interfaz/TrFrase.js';
import { __exTEn, tr, trEn, trPlural } from '../../resources/js/i18n/interfaz/index.js';

export const RAIZ = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
export const relativa = (abs) => path.relative(RAIZ, abs.split('?')[0]).split(path.sep).join('/');

export function archivosVue(dir = path.join(RAIZ, 'resources', 'js')) {
    const out = [];
    (function walk(d) {
        for (const e of fs.readdirSync(d, { withFileTypes: true }).sort((a, b) => (a.name < b.name ? -1 : 1))) {
            const p = path.join(d, e.name);
            if (e.isDirectory()) {
                if (p === path.join(RAIZ, 'resources', 'js', 'i18n')) continue;
                walk(p);
            } else if (e.name.endsWith('.vue')) out.push(p);
        }
    })(dir);
    return out;
}

// Pre-paso de prueba (en las dos compilaciones por igual): cada v-if, v-else-if y v-else pasa a ser v-if="true" y se
// quita v-show, para pintar todas las ramas; y se quitan los comentarios, como hace la compilación de producción
// (además, parse() de compiler-sfc guarda el AST en caché y al reanalizarlo los comentarios podían diferir). Con `ramas`,
// además, cada condición de una expresión pasa por `__rama()` (ver arriba).
const DIRECTIVAS_SIN_RAMAS = new Set(['for', 'slot', 'on', 'model', 'if', 'else-if', 'else', 'show', 'memo', 'once']);

function parsearExpresion(fuente) {
    for (const plugins of [[], ['typescript']]) {
        try {
            const programa = babelParse(`(${fuente})`, { plugins, sourceType: 'module' }).program;
            const st = programa.body[0];
            if (programa.body.length === 1 && st?.type === 'ExpressionStatement') return st.expression;
        } catch {
            // se intenta con el siguiente juego de plugins
        }
    }
    return null;
}

// `a ? b : c` → `__rama() ? b : c`;  `a || b` → `(__rama() ? (a) : null) || b`  (igual con ??). Con __rama() verdadero
// da lo mismo que con un comodín; con falso pinta la otra rama.
export function conRamas(fuente) {
    if (!fuente || !/\?|\|\|/.test(fuente)) return fuente;
    const ast = parsearExpresion(fuente);
    if (!ast) return fuente;
    const s = new MagicString(fuente);
    let cambio = false;
    (function visitar(n) {
        if (!n || typeof n !== 'object') return;
        if (Array.isArray(n)) { n.forEach(visitar); return; }
        if (typeof n.type !== 'string') return;
        if (n.type === 'ConditionalExpression') {
            s.overwrite(n.test.start - 1, n.test.end - 1, '__rama()');
            cambio = true;
            visitar(n.consequent);
            visitar(n.alternate);
            return;
        }
        if (n.type === 'LogicalExpression' && (n.operator === '||' || n.operator === '??')) {
            s.prependRight(n.left.start - 1, '(__rama() ? (');
            s.appendLeft(n.left.end - 1, ') : null)');
            cambio = true;
        }
        for (const k of Object.keys(n)) {
            if (k === 'loc' || k === 'start' || k === 'end' || k === 'extra' || /Comments$/.test(k)) continue;
            visitar(n[k]);
        }
    })(ast);
    if (!cambio) return fuente;
    const nueva = s.toString();
    return parsearExpresion(nueva) ? nueva : fuente;
}

function prepaso({ ramas, condiciones = true }) {
    const cambiar = (exp) => {
        if (!ramas || !exp || exp.type !== 4 || exp.isStatic) return;
        const nueva = conRamas(exp.content);
        if (nueva !== exp.content) {
            exp.content = nueva;
            exp.ast = undefined;
        }
    };
    return function quitarCondiciones(node) {
        if (node.type !== 0) return;
        (function visitar(n) {
            if (n.children) n.children = n.children.filter((c) => c.type !== 3);
            if (n.type === 1) {
                if (condiciones) {
                    n.props = n.props
                        .filter((p) => !(p.type === 7 && p.name === 'show'))
                        .map((p) => (p.type === 7 && ['if', 'else-if', 'else'].includes(p.name)
                            ? { ...p, name: 'if', rawName: 'v-if', exp: { type: 4, content: 'true', isStatic: false, constType: 0, loc: p.loc } }
                            : p));
                }
                for (const p of n.props) if (p.type === 7 && !DIRECTIVAS_SIN_RAMAS.has(p.name)) cambiar(p.exp);
            }
            if (n.type === 5) cambiar(n.content);
            (n.children || []).forEach(visitar);
        })(node);
    };
}

// Compila la plantilla de `abs`. Con `llavesDe` (ruta → llaves) aplica la transformación de textos. Devuelve el código o null.
// Con `ramas: false` no pasa las condiciones por __rama() (pinta una sola vez).
// Con `condiciones: false` deja v-if, v-else-if, v-else y v-show como están, para pintar con valores dados en `extra`
// (por ejemplo, la condición de país); los nombres sin valor siguen siendo comodines.
export function compilar(abs, { llavesDe = null, fuente = null, alAplicar = null, ramas = true, condiciones = true } = {}) {
    const src = fuente ?? fs.readFileSync(abs, 'utf8');
    const { descriptor } = parse(src, { filename: abs, cache: false });
    if (!descriptor.template || descriptor.template.src) return null;
    const nodeTransforms = [prepaso({ ramas, condiciones })];
    if (llavesDe) nodeTransforms.push(crearTransformador({ llavesDe, relativa, alAplicar }));
    const lang = descriptor.scriptSetup?.lang || descriptor.script?.lang;
    const r = compileTemplate({
        source: descriptor.template.content,
        ast: descriptor.template.ast,
        filename: abs,
        id: 'arnes',
        transformAssetUrls: false,
        compilerOptions: {
            mode: 'function',
            prefixIdentifiers: true,
            nodeTransforms,
            expressionPlugins: lang === 'ts' ? ['typescript'] : [],
        },
    });
    if (r.errors.length) throw new Error(`${relativa(abs)}: ${r.errors.map((e) => e.message || e).join('; ')}`);
    return lang === 'ts' ? sinTipos(r.code) : r.code;
}

// Las expresiones de una plantilla con lang="ts" pueden traer tipos (`el as HTMLElement`): en el navegador los quita Vite;
// aquí, esbuild, para poder correr el código. Va dentro de una función porque el modo 'function' termina en `return`.
function sinTipos(codigo) {
    if (!/\bas\b/.test(codigo)) return codigo;
    const envuelto = transformSync(`function __arnes() {\n${codigo}\n}`, { loader: 'ts', charset: 'utf8' }).code;
    return envuelto.slice(envuelto.indexOf('{') + 1, envuelto.lastIndexOf('}'));
}

// Constantes literales del <script> y del <script setup>: `const etiqueta = 'Región'` → { etiqueta: 'Región' }. Solo
// cadenas (incluidas las plantillas sin ${}), números y booleanos declarados en el primer nivel.
export function constantesDe(abs, { fuente = null } = {}) {
    const src = fuente ?? fs.readFileSync(abs, 'utf8');
    const { descriptor } = parse(src, { filename: abs, cache: false });
    const salida = {};
    for (const bloque of [descriptor.script, descriptor.scriptSetup]) {
        if (!bloque) continue;
        let programa;
        try {
            programa = babelParse(bloque.content, { sourceType: 'module', plugins: bloque.lang === 'ts' ? ['typescript'] : [] }).program;
        } catch {
            continue;
        }
        for (const st of programa.body) {
            if (st.type !== 'VariableDeclaration' || st.kind !== 'const') continue;
            for (const d of st.declarations) {
                const v = d.init;
                if (d.id?.type !== 'Identifier' || !v) continue;
                if (v.type === 'StringLiteral' || v.type === 'NumericLiteral' || v.type === 'BooleanLiteral') salida[d.id.name] = v.value;
                else if (v.type === 'TemplateLiteral' && v.expressions.length === 0) salida[d.id.name] = v.quasis[0].value.cooked;
            }
        }
    }
    return salida;
}

// ---------------------------------------------------------------------------------------------------------------
// Entradas estables

const DUMMY = Symbol('comodin');
export function comodin(ruta = 'x') {
    const f = function () {};
    return new Proxy(f, {
        get(_t, k) {
            if (k === DUMMY) return true;
            if (k === Symbol.toPrimitive || k === 'toString' || k === 'valueOf') return () => `‹${ruta}›`;
            if (k === Symbol.iterator) return function* () { yield comodin(`${ruta}[0]`); yield comodin(`${ruta}[1]`); };
            if (k === 'length') return 2;
            if (k === 'then' || typeof k === 'symbol' || k === '__v_isRef' || k === '__v_isVNode') return undefined;
            return comodin(`${ruta}.${String(k)}`);
        },
        apply() {
            return comodin(`${ruta}()`);
        },
        set() {
            return true;
        },
    });
}
const esComodin = (v) => typeof v === 'function' && v[DUMMY] === true;

function valorDeAtributo(v) {
    if (v == null || typeof v === 'boolean' || typeof v === 'number' || typeof v === 'string') return v;
    if (esComodin(v)) return String(v);
    if (typeof v === 'function') return undefined;
    try {
        return JSON.stringify(v, (_k, x) => (esComodin(x) ? String(x) : typeof x === 'function' ? undefined : x));
    } catch {
        return '[no serializable]';
    }
}

const cajas = new Map();
function caja(nombre) {
    const n = String(nombre);
    if (!cajas.has(n)) {
        cajas.set(n, Vue.defineComponent({
            name: 'Caja',
            inheritAttrs: false,
            render() {
                const attrs = {};
                for (const [k, v] of Object.entries(this.$attrs).sort(([a], [b]) => (a < b ? -1 : 1))) {
                    if (/^on[A-Z]/.test(k)) continue;
                    const x = valorDeAtributo(v);
                    if (x !== undefined && x !== null && x !== false) attrs[`p-${k.replace(/[^A-Za-z0-9_-]/g, '_')}`] = x;
                }
                const ranuras = Object.keys(this.$slots).sort().map((r) => Vue.h('x-ranura', { nombre: r }, this.$slots[r](comodin(`ranura.${r}`))));
                return Vue.h(`x-${n.replace(/[^A-Za-z0-9-]/g, '-').toLowerCase()}`, attrs, ranuras);
            },
        }));
    }
    return cajas.get(n);
}

const FUNCIONES_DE_IDIOMA = { tr, trEn, trPlural };

// Componentes de verdad que el arnés sí pinta (los de la propia capa de idioma).
const REALES = { TrFrase };

// `v-html` pasa el valor crudo a innerHTML y el renderizador de servidor lo mete tal cual en su búfer: un comodín ahí se
// recorre sin fin. Se pinta como texto (en las dos compilaciones por igual).
function propsDePrueba(props) {
    if (!props || !esComodin(props.innerHTML)) return props;
    return { ...props, innerHTML: String(props.innerHTML) };
}
const conProps = (crear) => (tipo, props, ...resto) => crear(tipo, propsDePrueba(props), ...resto);

const VueDePrueba = {
    ...Vue,
    createElementVNode: conProps(Vue.createElementVNode),
    createElementBlock: conProps(Vue.createElementBlock),
    createVNode: conProps(Vue.createVNode),
    createBlock: conProps(Vue.createBlock),
    resolveComponent: (n) => REALES[n] ?? caja(n),
    resolveDynamicComponent: (c) => caja(typeof c === 'string' ? c : 'dinamico'),
    resolveDirective: () => ({}),
    withDirectives: (vnode) => vnode,
    renderList: (fuente, fn, cache, indice) => (esComodin(fuente)
        ? [fn(comodin('item0'), 0, 0), fn(comodin('item1'), 1, 1)]
        : Vue.renderList(fuente, fn, cache, indice)),
    renderSlot: (_slots, nombre, _props, fallback) => Vue.h('x-salida-de-ranura', { nombre }, fallback ? fallback() : []),
};

// Pinta el código compilado con un contexto de comodines (y `extra` encima: por ejemplo { tr }).
// `exT` y `exTEn` son las funciones que reemplazan a `_ctx.__exT` y `_ctx.__exTEn` (como hace compilar/vite.js; la
// segunda, si no se da, es la del módulo de ejecución). tr, trEn y trPlural de la plantilla (los de useLocale) son los
// del módulo de ejecución, salvo que `extra` traiga otros. Si el código trae __rama() (compilado con ramas), se pinta dos
// veces, con las condiciones verdaderas y con las falsas, y se devuelven las dos salidas juntas.
export async function pintar(codigo, { exT, exTEn = __exTEn, extra = {} } = {}) {
    const fuente = codigo.replace(/\b_ctx\.(__exTEn|__exT)\b/g, '$1');
    const render = new Function('Vue', '__exT', '__exTEn', fuente)(VueDePrueba, exT, exTEn);
    const pase = async (rama) => {
        const base = comodin('ctx');
        const ctx = new Proxy({}, {
            get(_t, k) {
                if (k === '__rama') return () => rama;
                if (Object.prototype.hasOwnProperty.call(extra, k)) return extra[k];
                if (Object.prototype.hasOwnProperty.call(FUNCIONES_DE_IDIOMA, k)) return FUNCIONES_DE_IDIOMA[k];
                return base[k];
            },
            has: () => true,
            set: () => true,
        });
        const App = Vue.defineComponent({ render: () => render(ctx, []) });
        const app = Vue.createSSRApp(App);
        app.config.warnHandler = () => {};
        app.config.errorHandler = (e) => { throw e; };
        try {
            return await renderToString(app);
        } catch (e) {
            return `ERROR: ${e?.message ?? e}`;
        }
    };
    const verdadera = await pase(true);
    if (!/\b__rama\b/.test(fuente)) return verdadera;
    return `${verdadera}\n<!-- ramas falsas -->\n${await pase(false)}`;
}
