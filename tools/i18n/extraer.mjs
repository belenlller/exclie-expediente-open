#!/usr/bin/env node
// Catálogo de textos de interfaz en español del EMR.
//
// Uso, desde la raíz del repositorio:
//     node tools/i18n/extraer.mjs
//
// Recorre los .vue y .js de resources/js (sin resources/js/i18n) con el analizador de Vue
// (@vue/compiler-sfc) y con @babel/parser para el <script> y las expresiones del <template>.
// Escribe tools/i18n/catalogo.json (estable: mismo árbol, mismo archivo) y rehace el bloque
// automático de tools/i18n/RESUMEN.md (entre las marcas AUTO-INICIO y AUTO-FIN).
// No modifica código de la aplicación. Solo lee archivos del repositorio.
//
// Tipos de texto:
//   a  texto estático dentro del <template> (con sus {{ }} vecinos unidos como {0}, {1}…)
//   b  atributo estático de texto (label="…", title="…", placeholder="…"…)
//   c  cadena literal dentro de una interpolación o de un atributo dinámico / directiva
//   d  cadena del <script> (o de un .js) que termina mostrada al usuario
//
// Es una medición heurística: ver «Límites del método» en RESUMEN.md.

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { parse as parseSfc } from '@vue/compiler-sfc';
import { parse as babelParse, parseExpression } from '@babel/parser';
import { medirServidor } from './servidor.mjs';
import {
    LETRA, MARCA_FUERTE, normalizar, areaDe, grupoDe, ATRIBUTOS_TEXTO, ATRIBUTOS_NO_TEXTO, ETIQUETAS_SIN_TEXTO,
    DIRECTIVA_CONTEXTO, NOMBRE_DE_CONTEXTO, lineaDeTexto,
} from '../../resources/js/i18n/interfaz/compilar/reglas.js';
import { archivoDeArea, AREA_COMUN, EXCLUIDOS } from '../../resources/js/i18n/interfaz/compilar/reglas.js';
import { leerDiccionarios } from '../../resources/js/i18n/interfaz/compilar/diccionarios.js';

const AQUI = path.dirname(fileURLToPath(import.meta.url));
const RAIZ = path.resolve(AQUI, '..', '..');
const DIR_JS = path.join(RAIZ, 'resources', 'js');
const SALIDA = path.join(AQUI, 'catalogo.json');
const RESUMEN = path.join(AQUI, 'RESUMEN.md');
const VERSION = 1;

// ---------------------------------------------------------------------------------------------
// Archivos

function listarArchivos(dir) {
    const out = [];
    (function walk(d) {
        for (const e of fs.readdirSync(d, { withFileTypes: true }).sort((a, b) => cmp(a.name, b.name))) {
            const p = path.join(d, e.name);
            if (e.isDirectory()) {
                if (p === path.join(DIR_JS, 'i18n')) continue;
                walk(p);
            } else if (/\.(vue|js|ts)$/.test(e.name) && !e.name.endsWith('.d.ts')) {
                out.push(p);
            }
        }
    })(dir);
    return out;
}

function rel(p) {
    return path.relative(RAIZ, p).split(path.sep).join('/');
}

function cmp(a, b) {
    return a < b ? -1 : a > b ? 1 : 0;
}

// ---------------------------------------------------------------------------------------------
// Clasificación de cadenas

const PALABRAS_ES = new Set(('a de la el los las del para con sin por una un uno que en y o al se no su sus es más ' +
    'este esta estos estas ese esa al lo le les mi mis tu tus ya hay ha han fue son está están tiene ' +
    'aquí como cuando donde porque pero también todo todos toda todas nada otro otra entre sobre hasta desde').split(' '));
const PALABRAS_EN = new Set(('the of and to for with is are your you this that from by on in at be or not ' +
    'save cancel delete edit loading search settings dashboard email password login logout submit close next ' +
    'back success warning user users name date time file files upload download view add remove new yes open ' +
    'select all none home profile help show hide start stop play pause reset clear apply filter sort status ' +
    'please click here enter value values preview update create done error failed invalid required ' +
    'consultation consultations patient patients doctor doctors report reports notes summary details').split(' '));

function palabras(s) {
    return s.toLowerCase().split(/[^a-záéíóúñü]+/i).filter(Boolean);
}

// Patrones que delatan código, no texto para una persona.
function pareceCodigo(t0) {
    const t = t0.replace(/\{[A-Za-z_][A-Za-z0-9_]*\}/g, 'X'); // huecos {amount} de un texto con reemplazo propio
    if (/^(https?:|mailto:|tel:|data:|\/\/)/i.test(t)) return true;
    if (/^[\/#.@$]/.test(t) && !/\s/.test(t)) return true;               // rutas, selectores
    if (/=>|[{}]|\(\)|::|__|\$\{|;\S|^[^ ]*;$/.test(t)) return true;
    if (/\b\d+(px|rem|em|vh|vw|ms)\b|rgba?\(|var\(--/.test(t)) return true;
    if (/^mdi[-:]/.test(t)) return true;
    if (/^[A-Z]{1,6}[-_/:. ]?[A-Z]{0,6}$/.test(t) && /^[YMDHhmsA\-\/:. ,]+$/.test(t)) return true; // formatos de fecha
    if (/^[YMDHhmsaA\-\/:. ,]+$/.test(t) && /(YY|MM|DD|HH|mm|ss)/.test(t)) return true;
    if (/^[a-z]+\/[a-z0-9.+-]+$/.test(t)) return true;                   // tipos MIME (en minúsculas: «Disglucemia/IR» no)
    if (/^(Africa|America|Antarctica|Asia|Atlantic|Australia|Europe|Indian|Pacific|Etc)\/[A-Za-z0-9_\/+-]+$/.test(t)) return true; // zonas horarias
    if (!/\s/.test(t)) {
        if (/^[a-z0-9]+([_.:-][a-z0-9]+)+$/i.test(t) && !MARCA_FUERTE.test(t) && !/^[A-Z]{2,}-\d+$/.test(t)) return true; // a_b, a.b, a-b (no CIE-10)
        if (/^[a-z]+[A-Z][A-Za-z0-9]*$/.test(t)) return true;             // camelCase
        if (/^[A-Z][a-z0-9]+([A-Z][a-z0-9]*)+$/.test(t)) return true;     // PascalCase (componentes)
        if (/\.(vue|js|php|png|jpe?g|svg|pdf|json|css)$/i.test(t)) return true;
    } else {
        // lista de clases CSS: todas las piezas en minúscula y al menos una con guion o dos puntos, o con letras y cifras
        // juntas (mb-3, md:flex, h2). Una cifra sola no basta: «3 meses» es texto.
        const piezas = t.split(' ');
        if (piezas.every((p) => /^[a-z0-9!:-]+$/.test(p)) && (piezas.some((p) => /[-:]|[a-z]\d|\d[a-z]/.test(p))
            || piezas.filter((p) => !/^\d+$/.test(p)).every((p) => VALORES_DE_CODIGO.has(p)))) return true; // «0 auto»
    }
    return false;
}

function idiomaDe(t) {
    const w = palabras(t);
    let es = MARCA_FUERTE.test(t) ? 2 : 0;
    let en = 0;
    for (const p of w) {
        if (PALABRAS_ES.has(p)) es++;
        if (PALABRAS_EN.has(p)) en++;
        if (/(ción|sión|dad|mente|ado|ada|ados|adas|ido|ida|ar|er|ir)$/.test(p) && p.length > 3) es += 0.5;
        if (/(ing|tion|ed)$/.test(p) && p.length > 4 && !/ción/.test(p)) en += 0.5;
    }
    // Unidades y abreviaturas con barra (mg/dL, T/A, N/A, Izq/Ant): a cada lado una vocal o ninguna. «Peso/Edad» es texto.
    if (/^[^\s/]+\/[^\s/]+$/.test(t) && t.split('/').every((p) => (p.match(/[aeiouáéíóú]/gi) || []).length <= 1)) return 'sigla';
    // Siglas, unidades y ejemplos en mayúsculas (CURP, IMC, PEGJ900115ABC). Una palabra en mayúsculas (cinco letras o
    // más con dos vocales: «PAUSA», «NIVEL», «FIN DEL JUEGO») es texto, no sigla: pendientes.mjs la lista.
    const palabraEnMayusculas = (p) => p.length >= 5 && (p.match(/[aeiou]/g) || []).length >= 2;
    if (w.length && w.every((p) => p.length <= 6) && /^[A-Z0-9 ./+%()-]+$/.test(t) && /[A-Z]{2}/.test(t)
        && !w.some(palabraEnMayusculas) && !(w.length > 1 && w.some((p) => PALABRAS_ES.has(p)))) return 'sigla';
    if (en > es) return 'en';
    return 'es';
}

const MAYUSCULA_INICIAL = /^[¿¡"«(]?[A-ZÁÉÍÓÚÑ]/;

// ¿La cadena tiene forma de texto para una persona según qué tan seguro es el contexto?
//   'mostrar'  el contexto ya dice que se muestra (atributo de texto, llave label/title, snackbar…)
//   'nombre'   como 'mostrar', pero la pista es solo un nombre (errorMessage, etiquetaDe…): rechaza palabras sueltas en minúscula
//   'mapa'     valor de un objeto, elemento de arreglo, retorno o asignación sin nombre revelador
//   'generico' cualquier otro lugar
const VALORES_DE_CODIGO = new Set(('success error warning info primary secondary surface center middle left right top bottom ' +
    'default start end small large x-small x-large text outlined tonal flat elevated plain auto none true false bold normal ' +
    'block inline flex hidden visible absolute relative fixed sticky pointer transparent white black ltr rtl asc desc').split(' '));

function aceptar(t, nivel, marcas) {
    if (!LETRA.test(t)) return false;
    if (VALORES_DE_CODIGO.has(t)) return false;
    if (t.length > 1500) return false; // bloques de instrucciones o datos, no interfaz
    if (nivel === 'mostrar') {
        if (pareceCodigo(t) && !MARCA_FUERTE.test(t)) return false;
        return true;
    }
    if (nivel === 'nombre') {
        // el contexto lo sugiere solo el nombre de una variable, función o llave ambigua (status, error…)
        if (pareceCodigo(t) && !MARCA_FUERTE.test(t)) return false;
        if (/^[a-z]+$/.test(t) && !marcas.has('plural')) return false;
        return true;
    }
    if (pareceCodigo(t)) return false;
    if (MARCA_FUERTE.test(t)) return true;
    if (marcas.has('plural') && /^[a-záéíóúñ]{3,}$/i.test(t)) return true;
    // Cantidad y palabras: «3 meses», «1 consulta atendida hoy» (no «0 auto» ni «100 ms»).
    const conCifra = /^(\d+|\{\d+\}) ([a-záéíóúñü]{3,}( [a-záéíóúñü0-9]+)*)[.:]?$/.exec(t);
    if (conCifra && !conCifra[2].split(' ').some((p) => VALORES_DE_CODIGO.has(p))) return true;
    const w = t.split(/\s+/);
    if (nivel === 'mapa') {
        if (MAYUSCULA_INICIAL.test(t) && !/^[A-Z0-9_]+$/.test(t)) return true;
        if (w.length >= 2 && palabras(t).some((p) => PALABRAS_ES.has(p))) return true;
        return false;
    }
    // genérico
    if (w.length >= 2 && MAYUSCULA_INICIAL.test(t) && palabras(t).some((p) => PALABRAS_ES.has(p))) return true;
    if (w.length >= 3 && palabras(t).filter((p) => PALABRAS_ES.has(p)).length >= 1 && /^[A-Za-zÀ-ÿ¿¡]/.test(t)) return true;
    if (w.length >= 2 && MAYUSCULA_INICIAL.test(t) && /[.:?!…]$/.test(t)) return true;
    // «Glucosa capilar», «Email copiado»: mayúscula inicial y el resto palabras en minúscula
    if (/^[A-ZÁÉÍÓÚÑ][a-záéíóúñü]+( [a-záéíóúñü0-9]+)+[.:?!…]?$/.test(t)) return true;
    return false;
}

// ---------------------------------------------------------------------------------------------
// Contexto de una cadena en JavaScript

const LLAVES_TEXTO = /^(title|subtitle|text|label|labels|message|mensaje|msg|description|descripcion|desc|hint|placeholder|tooltip|caption|header|heading|helper|help|ayuda|error|errors|errorMessage|detail|summary|resumen|titulo|subtitulo|etiqueta|texto|aviso|nota|legend|question|pregunta|unit|unidad|suffix|prefix|empty|emptyText|noDataText|confirmText|cancelText|okText|buttonText|actionText|cta|info|warning|success|content|body|lead|alt|ariaLabel|tip|tips|instrucciones|instructions|explicacion|motivo|razon|reason|accion|action)$|(Label|Text|Title|Message|Hint|Placeholder|Tooltip|Description|Msg|Texto|Titulo|Mensaje|Etiqueta)$/;
const LLAVES_NO_TEXTO = /^(icon|icono|prependIcon|appendIcon|color|bg|bgColor|class|className|variant|density|size|type|key|id|to|href|url|route|routeName|path|component|field|model|prop|align|width|height|method|format|mime|accept|mode|theme|ref|name_key|slug|code|codigo|clave|permission|permiso|role|rol|endpoint|src|style|tag|el|selector|event|channel|gradient|shape|pattern|regex|locale|lang|timezone|currency)$/i;
const NOMBRE_CODIGO = /(color|colour|icon|icono|class|clase|variant|severity|tone|textAlign|textBaseline|font|fillStyle|strokeStyle|lineCap|lineJoin|globalCompositeOperation|cursor|display|key|route|url|href|path)$/i;
const NOMBRE_TEXTO = /(message|mensaje|msg|error|texto|text|title|titulo|label|etiqueta|aviso|alert|hint|placeholder|descripcion|description|tooltip|notice|warning|status|estado|subtitle|caption|leyenda|ayuda|prompt)/i;
const LLAMADAS_MOSTRAR = new Set(['alert', 'confirm', 'prompt', 'show', 'showError', 'showSuccess', 'showWarning', 'showInfo',
    'error', 'success', 'warning', 'info', 'notify', 'add', 'toast', 'setError', 'Error', 'TypeError', 'mostrarError', 'avisar',
    'push', 'unshift', 'reject', 'setCustomValidity', 'fillText', 'strokeText', 'copyToClipboard', 'copiar']);
const LLAMADAS_EXCLUIDAS = new Set(['log', 'warn', 'debug', 'trace', 'dir', 'table', 'group', 'groupEnd', 'time', 'timeEnd',
    'route', 'visit', 'get', 'post', 'put', 'patch', 'delete', 'request', 'fetch', 'emit', '$emit', 'querySelector',
    'querySelectorAll', 'getElementById', 'getElementsByClassName', 'addEventListener', 'removeEventListener', 'getItem',
    'setItem', 'removeItem', 'require', 'import', 'includes', 'indexOf', 'lastIndexOf', 'startsWith', 'endsWith', 'split',
    'replace', 'replaceAll', 'match', 'matchAll', 'test', 'exec', 'search', 'setAttribute', 'getAttribute', 'hasAttribute',
    'removeAttribute', 'contains', 'toggle', 'createElement', 'defineEmits', 'inject', 'provide', 'useForm',
    'useStorage', 'useLocalStorage', 'watch', 'Date', 'RegExp', 'Intl', 'DateTimeFormat', 'NumberFormat', 'toLocaleDateString',
    'toLocaleTimeString', 'toLocaleString', 'toFixed', 'padStart', 'padEnd', 'charAt', 'localeCompare', 'has', 'delete',
    'append', 'set', 'onKeyStroke', 'useMediaQuery', 'matchMedia', 'postMessage', 'open', 'download', 'createObjectURL',
    'Blob', 'File', 'FormData', 'URLSearchParams', 'URL', 'setProperty', 'getPropertyValue', 'getContext', 'Worker',
    'defineAsyncComponent', 'resolveComponent', 'h', 'mark', 'measure', 'channel', 'private', 'listen', 'leave',
    'listenForWhisper', 'whisper', 'stopListening', 'insertAdjacentHTML', 'execCommand', 'format', 'parse', 'stringify',
    'getPropertyValue', 'item', 'reload', 'only', 'except', 'can', 'hasRole', 'hasPermission', 'useRoute', 'router', 'axios',
    'fill', 'font', 'fillStyle', 'strokeStyle', 'replaceState', 'pushState', 'scrollIntoView', 'atob', 'btoa',
    'Symbol', 'requestAnimationFrame', 'animate', 'normalize']);
// encodeURIComponent sí puede llevar texto visible (mensaje prellenado de WhatsApp): se trata como genérico.
const LLAMADAS_PASO = new Set(['ref', 'reactive', 'shallowRef', 'computed', 'readonly', 'markRaw', 'freeze', 'String',
    'trim', 'toUpperCase', 'toLowerCase', 'concat', 'filter', 'map', 'find', 'sort', 'slice', 'reduce', 'forEach', 'resolve', 'then',
    'catch', 'finally', 'nextTick', 'setTimeout', 'Promise', 'Boolean', 'Array', 'from', 'of', 'assign', 'entries', 'values', 'keys',
    'fromEntries']);
const LLAMADAS_TR = new Set(['tr']);
// trEn('<contexto>')(…) y trEn('<contexto>')`…`: el contexto es el texto literal del primer argumento.
function contextoDeTrEn(n) {
    if (!n || (n.type !== 'CallExpression' && n.type !== 'OptionalCallExpression')) return null;
    if (nombreLlamada(n.callee) !== 'trEn' || n.callee.type === 'CallExpression') return null;
    const a = n.arguments[0];
    return a && a.type === 'StringLiteral' ? a.value : '';
}
// Marcas que no pasan de una plantilla de JavaScript a lo que va dentro de sus ${}: lo de adentro es un valor que se
// pinta tal cual, no parte de la frase (en tr`Hola ${x ? 'señor' : 'señora'}` solo la frase pasa por tr).
const MARCAS_DE_LA_FRASE = new Set(['envuelto_tr', 'interpolado']);
const LLAMADAS_LLAVE = new Set(['t', '$t', 'tFor', 'useT', '__', 'trans']);
const COMPARADORES = new Set(['===', '!==', '==', '!=', '<', '>', '<=', '>=', 'in', 'instanceof']);

function nombreLlamada(callee) {
    if (!callee) return '';
    if (callee.type === 'Identifier') return callee.name;
    if (callee.type === 'MemberExpression' || callee.type === 'OptionalMemberExpression') {
        if (!callee.computed && callee.property.type === 'Identifier') return callee.property.name;
        if (callee.property.type === 'StringLiteral') return callee.property.value;
    }
    if (callee.type === 'OptionalCallExpression' || callee.type === 'CallExpression') return nombreLlamada(callee.callee);
    return '';
}

function nombreCompleto(n) {
    if (!n) return '';
    if (n.type === 'Identifier') return n.name;
    if (n.type === 'ThisExpression') return 'this';
    if ((n.type === 'MemberExpression' || n.type === 'OptionalMemberExpression') && !n.computed) {
        return `${nombreCompleto(n.object)}.${n.property.name ?? ''}`;
    }
    return '';
}

function nombreDeDestino(n) {
    // errorMessage.value → errorMessage ; form.errors.nombre → nombre ; state.titulo → titulo
    if (!n) return '';
    if (n.type === 'Identifier') return n.name;
    if ((n.type === 'MemberExpression' || n.type === 'OptionalMemberExpression') && !n.computed) {
        const p = n.property.name;
        if (p === 'value') return nombreDeDestino(n.object);
        return p;
    }
    return '';
}

function llaveDe(prop) {
    const k = prop.key;
    if (!k) return '';
    if (k.type === 'Identifier') return k.name;
    if (k.type === 'StringLiteral') return k.value;
    if (k.type === 'NumericLiteral') return String(k.value);
    return '';
}

function esPruebaPlural(test) {
    let hay = false;
    (function v(n) {
        if (!n || typeof n !== 'object' || hay) return;
        if (n.type === 'BinaryExpression' && COMPARADORES.has(n.operator)) {
            if ((n.right?.type === 'NumericLiteral' && n.right.value === 1) || (n.left?.type === 'NumericLiteral' && n.left.value === 1)) hay = true;
        }
        for (const k of Object.keys(n)) {
            if (k === 'loc' || k === 'start' || k === 'end' || k === 'extra') continue;
            const c = n[k];
            if (Array.isArray(c)) c.forEach(v);
            else if (c && typeof c.type === 'string') v(c);
        }
    })(test);
    return hay;
}

function esLiteral(n) {
    return n && (n.type === 'StringLiteral' || (n.type === 'TemplateLiteral' && n.expressions.length === 0));
}

function esSufijoPlural(n) {
    // cond ? 's' : ''   o   cond ? 'es' : ''
    return n && n.type === 'ConditionalExpression' && esLiteral(n.consequent) && esLiteral(n.alternate)
        && [valorLiteral(n.consequent), valorLiteral(n.alternate)].every((v) => v.length <= 3)
        && [valorLiteral(n.consequent), valorLiteral(n.alternate)].some((v) => /^(s|es|n|en)$/.test(v));
}

function valorLiteral(n) {
    if (n.type === 'StringLiteral') return n.value;
    return n.quasis.map((q) => q.value.cooked ?? q.value.raw).join('');
}

// Recorre un AST de Babel y llama a emitir(texto, nodo, ctx) por cada cadena aceptada.
function recorrerJs(ast, ctxInicial, emitir, stats) {
    function ctxCon(ctx, cambios) {
        const c = { ...ctx, ...cambios };
        if (cambios.marcas) c.marcas = new Set([...ctx.marcas, ...cambios.marcas]);
        return c;
    }

    function cadena(nodo, ctx) {
        if (ctx.nivel === 'saltar') return;
        let texto;
        const marcas = new Set(ctx.marcas);
        if (nodo.type === 'StringLiteral') {
            texto = nodo.value;
        } else {
            // TemplateLiteral: el texto lleva {0}, {1}… en lugar de cada ${…}
            texto = '';
            nodo.quasis.forEach((q, i) => {
                texto += q.value.cooked ?? q.value.raw;
                if (i < nodo.expressions.length) texto += `{${i}}`;
            });
            if (nodo.expressions.length) marcas.add('interpolado');
            // `${n} ingrediente${n !== 1 ? 's' : ''}`
            if (nodo.expressions.some((e) => esSufijoPlural(e) || (e.type === 'ConditionalExpression' && esPruebaPlural(e.test)))) {
                marcas.add('plural');
                stats.casosPlural.add(`${stats.archivo}:${(nodo.loc?.start.line ?? 0) + stats.desfase}`);
            }
        }
        const t = normalizar(texto);
        const soloTexto = t.replace(/\{\d+\}/g, ' ');
        if (/^(s|es|n|en)$/.test(t) && (marcas.has('plural') || marcas.has('concatenado'))) {
            stats.fragmentosPlural.n++; // sufijo de plural suelto: se cuenta, no entra al catálogo
            return;
        }
        // Lo que ya va dentro de tr() o tr`…` es texto por declaración del código: basta con que tenga letras.
        const declarado = marcas.has('envuelto_tr') && LETRA.test(soloTexto || t);
        if (!declarado && !aceptar(normalizar(soloTexto) || t, ctx.nivel, marcas)) return;
        if (/<\/?[a-z][a-z0-9-]*[\s>\/]/i.test(texto)) marcas.add('html');
        // El contexto solo cuenta para lo que se traduce: lo envuelto con trEn/trPlural, o lo que la plantilla envuelve
        // sola (hojas de una expresión dentro de v-contexto, que llegan sin envuelto_tr y con `sentido`).
        emitir(t, nodo, { ...ctx, marcas });
    }

    function v(n, ctx) {
        if (!n || typeof n !== 'object') return;
        switch (n.type) {
            case 'StringLiteral':
                return cadena(n, ctx);
            case 'TemplateLiteral': {
                cadena(n, ctx);
                // lo de adentro de ${…} se muestra si la plantilla se muestra, pero no es parte de la frase: no hereda
                // envuelto_tr (no pasa por tr) ni el contexto de la frase
                const adentro = {
                    ...ctx, nivel: ctx.nivel === 'mostrar' ? 'nombre' : ctx.nivel, via: ctx.via,
                    marcas: new Set([...ctx.marcas].filter((m) => !MARCAS_DE_LA_FRASE.has(m))),
                    sentido: ctx.marcas.has('envuelto_tr') ? undefined : ctx.sentido,
                };
                n.expressions.forEach((e) => v(e, adentro));
                return;
            }
            case 'TaggedTemplateExpression': {
                // tr`… ${x} …` y trEn('ctx')`…` (tools/i18n/MECANISMO.md): se mide como la plantilla, ya envuelta.
                if (ctx.nivel === 'saltar') return;
                if (n.tag?.type === 'Identifier' && n.tag.name === 'tr') {
                    return v(n.quasi, ctxCon(ctx, { nivel: 'mostrar', via: 'tr()', marcas: ['envuelto_tr'], sentido: undefined }));
                }
                const sentido = contextoDeTrEn(n.tag);
                if (sentido !== null) {
                    return v(n.quasi, ctxCon(ctx, { nivel: 'mostrar', via: 'tr()', marcas: ['envuelto_tr'], sentido: sentido || undefined }));
                }
                return;
            }
            case 'AssignmentPattern': {
                // Valor por omisión de un parámetro o de una desestructuración: (msg = 'Listo') o { titulo = 'X' }.
                const nom = n.left?.type === 'Identifier' ? n.left.name : '';
                let hijo;
                if (LLAVES_NO_TEXTO.test(nom) || NOMBRE_CODIGO.test(nom)) hijo = { nivel: 'generico', via: nom };
                else if (NOMBRE_TEXTO.test(nom)) hijo = { nivel: 'nombre', via: nom };
                else hijo = { nivel: 'mapa', via: nom || ctx.via };
                return v(n.right, ctxCon(ctx, { ...hijo, nivel: ctx.nivel === 'saltar' ? 'saltar' : hijo.nivel }));
            }
            case 'ImportDeclaration':
            case 'ExportAllDeclaration':
            case 'ImportExpression':
            case 'Directive':
            case 'DirectiveLiteral':
            case 'RegExpLiteral':
            case 'TSLiteralType':
            case 'TSTypeAnnotation':
            case 'TSTypeAliasDeclaration':
            case 'TSInterfaceDeclaration':
            case 'TSEnumDeclaration':
            case 'TSTypeParameterInstantiation':
                return;
            case 'ExportNamedDeclaration':
                return v(n.declaration, ctx);
            case 'CallExpression':
            case 'OptionalCallExpression':
            case 'NewExpression': {
                const nom = nombreLlamada(n.callee);
                const completo = nombreCompleto(n.callee);
                if (ctx.nivel !== 'saltar') {
                    // trEn('ctx')('Recetas'): la frase va envuelta y con su contexto.
                    const sentido = contextoDeTrEn(n.callee);
                    if (sentido !== null) {
                        n.arguments.forEach((a, i) => v(a, ctxCon(ctx, i === 0
                            ? { nivel: 'mostrar', via: 'tr()', marcas: ['envuelto_tr'], sentido: sentido || undefined }
                            : { nivel: 'generico' })));
                        return;
                    }
                    // trEn('ctx') sin llamar: el nombre del contexto no es texto.
                    if (nom === 'trEn' && n.callee.type !== 'CallExpression') return;
                    // trPlural(n, 'uno', 'varios', { valores, esUno, contexto }): las dos formas van envueltas.
                    if (nom === 'trPlural') {
                        const opciones = n.arguments[3];
                        let sentido2;
                        if (opciones?.type === 'ObjectExpression') {
                            const p = opciones.properties.find((x) => llaveDe(x) === 'contexto');
                            if (p?.value?.type === 'StringLiteral') sentido2 = p.value.value;
                        }
                        n.arguments.forEach((a, i) => {
                            if (i === 1 || i === 2) v(a, ctxCon(ctx, { nivel: 'mostrar', via: 'trPlural()', marcas: ['envuelto_tr', 'plural'], sentido: sentido2 }));
                            else if (i === 3 && a.type === 'ObjectExpression') {
                                for (const p of a.properties) if (llaveDe(p) === 'valores') v(p.value, ctxCon(ctx, { nivel: 'generico', sentido: undefined }));
                            } else v(a, ctxCon(ctx, { nivel: 'generico', sentido: undefined }));
                        });
                        stats.casosPlural.add(`${stats.archivo}:${(n.loc?.start.line ?? 0) + stats.desfase}`);
                        return;
                    }
                }
                let hijo;
                if (/^console\./.test(completo) || LLAMADAS_LLAVE.has(nom)) hijo = { nivel: 'saltar' };
                else if (nom === 'emit' || nom === '$emit') hijo = { nivel: 'saltar', resto: 'generico', via: 'emit()' };
                else if (LLAMADAS_TR.has(nom)) hijo = { nivel: 'mostrar', via: 'tr()', marcas: ['envuelto_tr'], sentido: undefined };
                else if (LLAMADAS_MOSTRAR.has(nom) && !(nom === 'push' && !/(error|mensaje|message|aviso|warning)/i.test(completo))
                    && !(nom === 'add' && !/(toast|aviso|notif)/i.test(completo))
                    && !(['error', 'warning', 'info', 'success'].includes(nom) && !/(snackbar|toast|notif|aviso)/i.test(completo))) {
                    hijo = { nivel: 'mostrar', via: `${nom}()` };
                } else if (nom === 'open' && /(confirm|dialog|modal|aviso)/i.test(completo)) {
                    hijo = { nivel: 'mostrar', via: `${completo}()` };
                } else if (LLAMADAS_EXCLUIDAS.has(nom) || /^(axios|router|window\.location|localStorage|sessionStorage|document)\b/.test(completo)) {
                    hijo = { nivel: 'saltar' };
                } else if (LLAMADAS_PASO.has(nom)) hijo = {};
                else hijo = { nivel: ctx.nivel === 'saltar' ? 'saltar' : 'generico', via: nom ? `${nom}()` : ctx.via };
                // El objeto de una llamada a método excluido (['A','B'].includes(x)) no se muestra.
                const callee = n.callee;
                if ((callee.type === 'MemberExpression' || callee.type === 'OptionalMemberExpression') && LLAMADAS_EXCLUIDAS.has(nom)) {
                    v(callee.object, ctxCon(ctx, { nivel: 'saltar' }));
                } else {
                    v(callee, ctxCon(ctx, { nivel: ctx.nivel === 'saltar' ? 'saltar' : 'generico' }));
                }
                const mostrarSoloPrimero = hijo.nivel === 'mostrar' && !(hijo.marcas ?? []).includes('envuelto_tr');
                n.arguments.forEach((a, i) => {
                    let h = hijo;
                    if (mostrarSoloPrimero && i > 0) h = { ...hijo, nivel: 'generico' };
                    if (hijo.resto && i > 0) h = { ...hijo, nivel: hijo.resto }; // emit('evento', 'mensaje que el padre muestra')
                    v(a, ctxCon(ctx, h));
                });
                return;
            }
            case 'ObjectProperty':
            case 'Property': {
                if (n.computed) v(n.key, ctxCon(ctx, { nivel: 'generico' }));
                const k = llaveDe(n);
                let hijo;
                // llave de código (icon, color, type…): solo entra con acento, ñ, ¿ o ¡ o frase clara
                if (LLAVES_NO_TEXTO.test(k)) hijo = { nivel: ctx.nivel === 'saltar' ? 'saltar' : 'generico', via: k };
                else if (LLAVES_TEXTO.test(k)) hijo = { nivel: ctx.nivel === 'saltar' ? 'saltar' : (/^(error|errors|info|warning|success|action|accion|status|content|body|unit|unidad|empty|code)$/.test(k) ? 'nombre' : 'mostrar'), via: k };
                else hijo = { nivel: ctx.nivel === 'saltar' ? 'saltar' : 'mapa', via: k || ctx.via };
                return v(n.value, ctxCon(ctx, hijo));
            }
            case 'ObjectMethod':
            case 'ClassMethod':
                (n.params || []).forEach((p) => v(p, ctxCon(ctx, { nivel: ctx.nivel === 'saltar' ? 'saltar' : 'generico' })));
                return v(n.body, ctxCon(ctx, { funcion: llaveDe(n) }));
            case 'BinaryExpression': {
                if (COMPARADORES.has(n.operator)) {
                    v(n.left, ctxCon(ctx, { nivel: 'saltar' }));
                    v(n.right, ctxCon(ctx, { nivel: 'saltar' }));
                    return;
                }
                if (n.operator === '+') {
                    const ops = [];
                    (function aplanar(x) {
                        if (x.type === 'BinaryExpression' && x.operator === '+') { aplanar(x.left); aplanar(x.right); }
                        else ops.push(x);
                    })(n);
                    const hayLiteral = ops.some((o) => o.type === 'StringLiteral' || o.type === 'TemplateLiteral');
                    const hayOtro = ops.some((o) => o.type !== 'StringLiteral' && o.type !== 'TemplateLiteral');
                    const plural = ops.some(esSufijoPlural);
                    const marcas = [];
                    if (hayLiteral && hayOtro) marcas.push('concatenado');
                    if (plural) marcas.push('plural');
                    if (plural) stats.casosPlural.add(`${stats.archivo}:${(n.loc?.start.line ?? 0) + stats.desfase}`);
                    ops.forEach((o) => v(o, ctxCon(ctx, { marcas })));
                    return;
                }
                v(n.left, ctx); v(n.right, ctx);
                return;
            }
            case 'ConditionalExpression': {
                v(n.test, ctxCon(ctx, { nivel: 'saltar' }));
                if (esPruebaPlural(n.test) && (esLiteral(n.consequent) || esLiteral(n.alternate))) {
                    stats.casosPlural.add(`${stats.archivo}:${(n.loc?.start.line ?? 0) + stats.desfase}`);
                    v(n.consequent, ctxCon(ctx, { marcas: ['plural'] }));
                    v(n.alternate, ctxCon(ctx, { marcas: ['plural'] }));
                    return;
                }
                v(n.consequent, ctx); v(n.alternate, ctx);
                return;
            }
            case 'LogicalExpression':
                v(n.left, ctx); v(n.right, ctx);
                return;
            case 'IfStatement':
            case 'WhileStatement':
            case 'DoWhileStatement':
                v(n.test, ctxCon(ctx, { nivel: 'saltar' }));
                v(n.consequent ?? n.body, ctx); v(n.alternate, ctx);
                return;
            case 'SwitchStatement':
                v(n.discriminant, ctxCon(ctx, { nivel: 'saltar' }));
                n.cases.forEach((c) => { v(c.test, ctxCon(ctx, { nivel: 'saltar' })); c.consequent.forEach((s) => v(s, ctx)); });
                return;
            case 'MemberExpression':
            case 'OptionalMemberExpression':
                v(n.object, ctx);
                if (n.computed) v(n.property, ctxCon(ctx, { nivel: 'saltar' }));
                return;
            case 'AssignmentExpression': {
                const nom = nombreDeDestino(n.left);
                v(n.left, ctxCon(ctx, { nivel: 'saltar' }));
                let hijo;
                if (LLAVES_NO_TEXTO.test(nom) || NOMBRE_CODIGO.test(nom)) hijo = { nivel: 'generico', via: nom };
                else if (NOMBRE_TEXTO.test(nom)) hijo = { nivel: 'nombre', via: nom };
                else hijo = { nivel: 'mapa', via: nom || ctx.via };
                return v(n.right, ctxCon(ctx, hijo));
            }
            case 'VariableDeclarator': {
                const nom = n.id?.type === 'Identifier' ? n.id.name : '';
                // const { titulo = 'Pacientes' } = defineProps(…): los valores por omisión de la desestructuración.
                if (n.id && n.id.type !== 'Identifier') v(n.id, ctxCon(ctx, { nivel: ctx.nivel === 'saltar' ? 'saltar' : 'generico' }));
                let hijo;
                if (LLAVES_NO_TEXTO.test(nom) || NOMBRE_CODIGO.test(nom)) hijo = { nivel: 'generico', via: nom, funcion: nom };
                else if (NOMBRE_TEXTO.test(nom)) hijo = { nivel: 'nombre', via: nom, funcion: nom };
                else hijo = { nivel: 'mapa', via: nom || ctx.via, funcion: nom || ctx.funcion };
                return v(n.init, ctxCon(ctx, hijo));
            }
            case 'FunctionDeclaration':
                (n.params || []).forEach((p) => v(p, ctxCon(ctx, { nivel: 'generico' })));
                return v(n.body, ctxCon(ctx, { funcion: n.id?.name ?? ctx.funcion, nivel: 'generico' }));
            case 'ArrowFunctionExpression':
            case 'FunctionExpression':
                (n.params || []).forEach((p) => v(p, ctxCon(ctx, { nivel: ctx.nivel === 'saltar' ? 'saltar' : 'generico' })));
                // El cuerpo de una función hereda el nombre de quien la recibe (const etiquetaDe = (x) => …).
                if (n.body.type !== 'BlockStatement') return v(n.body, ctxCon(ctx, { nivel: ctx.nivel === 'saltar' ? 'saltar' : (ctx.nivel === 'mostrar' || ctx.nivel === 'nombre' ? 'nombre' : 'mapa') }));
                return v(n.body, ctxCon(ctx, { nivel: ctx.nivel === 'mostrar' || ctx.nivel === 'nombre' ? 'nombre' : 'generico' }));
            case 'ReturnStatement': {
                const nf = ctx.funcion || '';
                const nivel = NOMBRE_CODIGO.test(nf) ? 'generico'
                    : NOMBRE_TEXTO.test(nf) || /(label|nombre|name|texto|format|describ|titulo|leyenda|resumen|estado|status)/i.test(nf) ? 'nombre' : 'mapa';
                return v(n.argument, ctxCon(ctx, { nivel: ctx.nivel === 'saltar' ? 'saltar' : nivel, via: nf ? `return ${nf}` : 'return' }));
            }
            case 'ThrowStatement':
                return v(n.argument, ctxCon(ctx, { nivel: 'mostrar', via: 'throw' }));
            case 'ArrayExpression':
                n.elements.forEach((e) => v(e, ctxCon(ctx, { nivel: ctx.nivel === 'generico' ? 'mapa' : ctx.nivel })));
                return;
            default:
                for (const k of Object.keys(n)) {
                    if (k === 'loc' || k === 'start' || k === 'end' || k === 'extra' || k === 'leadingComments'
                        || k === 'trailingComments' || k === 'innerComments' || k === 'typeAnnotation' || k === 'returnType'
                        || k === 'typeParameters') continue;
                    const c = n[k];
                    if (Array.isArray(c)) c.forEach((x) => v(x, ctx));
                    else if (c && typeof c.type === 'string') v(c, ctx);
                }
        }
    }
    v(ast, { nivel: 'generico', marcas: new Set(), via: '', funcion: '', sentido: undefined, ...ctxInicial, marcas: new Set(ctxInicial.marcas ?? []) });
}

function plugins(lang) {
    return lang === 'ts' || lang === 'tsx' ? ['typescript'] : ['jsx'];
}

function parsearPrograma(codigo, lang) {
    try {
        return babelParse(codigo, { sourceType: 'module', plugins: plugins(lang), errorRecovery: true, allowReturnOutsideFunction: true });
    } catch {
        try {
            return babelParse(codigo, { sourceType: 'module', plugins: lang === 'ts' ? [] : ['typescript'], errorRecovery: true });
        } catch {
            return null;
        }
    }
}

function parsearExpresion(codigo, lang) {
    try {
        return parseExpression(codigo, { plugins: plugins(lang), errorRecovery: true });
    } catch {
        // manejadores de evento con varias sentencias: «a = 1; b()»
        return parsearPrograma(codigo, lang);
    }
}

// ---------------------------------------------------------------------------------------------
// Plantilla de Vue

const ATRIBUTOS_LISTA = /^(items|headers|options|steps|tabs|columns|choices|opciones|suggestions|rules|chips|hints|labels|menu-items|actions)$/i;
const DIRECTIVAS_SALTAR = new Set(['if', 'else-if', 'show', 'model', 'for', 'slot', 'memo', 'once', 'pre', 'cloak', 'is']);
const ETIQUETAS_EN_LINEA = new Set(['strong', 'b', 'em', 'i', 'u', 's', 'a', 'span', 'br', 'small', 'code', 'kbd', 'mark', 'sup', 'sub',
    'abbr', 'Link', 'router-link', 'inertia-link', 'q', 'cite', 'del', 'ins']);

function recorrerPlantilla(ast, archivo, lang, emitir, stats) {
    // `sentido`: el contexto de v-contexto que rodea a la expresión. Solo vale para lo que la plantilla envuelve sola;
    // lo que va dentro de tr(…) no lo hereda (tr no lo recibe), y trEn('x')(…) pone el suyo.
    const marcarDirective = (exp, nivel, via, tipo, sentido) => {
        if (!exp || !exp.content || !exp.content.trim()) return;
        const arbol = parsearExpresion(exp.content, lang);
        if (!arbol) { stats.expresionesSinParsear++; return; }
        const linea0 = exp.loc.start.line - 1;
        const col0 = exp.loc.start.column - 1;
        recorrerJs(arbol, { nivel, via, sentido }, (t, nodo, ctx) => {
            const l = nodo.loc.start.line;
            emitir({
                texto: t,
                linea: linea0 + l,
                columna: (l === 1 ? col0 : 0) + nodo.loc.start.column + 1,
                tipo,
                contexto: ctx.via || via,
                marcas: ctx.marcas,
                sentido: ctx.sentido,
            });
        }, { ...stats, archivo, desfase: linea0 });
    };

    function hijos(n) {
        return n.children || [];
    }

    function visitar(n, dentroSinTexto, sentidoPadre) {
        if (n.type === 1) { // ELEMENT
            const sinTexto = dentroSinTexto || ETIQUETAS_SIN_TEXTO.has(n.tag);
            // v-contexto:<nombre> (compilar/plantilla.js): vale para este elemento y todo lo que tiene adentro.
            const marca = n.props.find((p) => p.type === 7 && p.name === DIRECTIVA_CONTEXTO && p.arg?.isStatic);
            const sentido = marca && NOMBRE_DE_CONTEXTO.test(marca.arg.content) ? marca.arg.content : sentidoPadre;
            for (const p of n.props) {
                if (p.type === 6) { // atributo estático
                    if (!p.value) continue;
                    const t = normalizar(p.value.content);
                    if (!LETRA.test(t)) continue;
                    if (n.tag === 'TrFrase' && p.name === 'texto') {
                        // Frase con HTML en línea que traduce i18n/interfaz/TrFrase.js (huecos {n} = ranuras).
                        stats.atributosEstaticos[p.name] = (stats.atributosEstaticos[p.name] || 0) + 1;
                        emitir({
                            texto: t, linea: p.value.loc.start.line, columna: p.value.loc.start.column, tipo: 'b',
                            contexto: 'TrFrase[texto]', marcas: new Set(['envuelto_tr', ...(/\{\d+\}/.test(t) ? ['interpolado'] : [])]),
                        });
                        continue;
                    }
                    const esTexto = ATRIBUTOS_TEXTO.test(p.name) && !ATRIBUTOS_NO_TEXTO.test(p.name);
                    const valorVisible = /^(model-value|value)$/.test(p.name); // p. ej. campo de solo lectura con texto fijo
                    const ok = esTexto ? aceptar(t, 'mostrar', new Set())
                        : ((!ATRIBUTOS_NO_TEXTO.test(p.name) || valorVisible) && aceptar(t, 'generico', new Set()));
                    if (!ok) continue;
                    stats.atributosEstaticos[p.name] = (stats.atributosEstaticos[p.name] || 0) + 1;
                    emitir({
                        texto: t, linea: p.value.loc.start.line, columna: p.value.loc.start.column,
                        tipo: 'b', contexto: `${n.tag}[${p.name}]`, marcas: new Set(/<\/?[a-z]/i.test(t) ? ['html'] : []),
                        sentido: esTexto ? sentido : undefined,
                    });
                } else if (p.type === 7) { // directiva
                    stats.directivas++;
                    if (p.name === 'html') stats.vHtml++;
                    if (DIRECTIVAS_SALTAR.has(p.name)) {
                        if (p.name === 'for' && p.exp) {
                            // v-for="x in ['A','B']": solo el lado derecho
                            const m = /\s+(?:in|of)\s+([\s\S]+)$/.exec(p.exp.content);
                            if (m && /^\s*\[/.test(m[1])) {
                                const desp = p.exp.content.length - m[1].length;
                                const lineas = p.exp.content.slice(0, desp).split('\n');
                                const falsoExp = {
                                    content: m[1],
                                    loc: { start: { line: p.exp.loc.start.line + lineas.length - 1, column: lineas.length > 1 ? lineas.at(-1).length + 1 : p.exp.loc.start.column + desp } },
                                };
                                marcarDirective(falsoExp, 'mapa', 'v-for', 'c');
                            }
                        }
                        continue;
                    }
                    if (p.name === 'bind') {
                        const arg = p.arg && p.arg.isStatic ? p.arg.content : '';
                        if (!arg) { marcarDirective(p.exp, 'generico', 'v-bind', 'c'); continue; }
                        if (ATRIBUTOS_TEXTO.test(arg) && !ATRIBUTOS_NO_TEXTO.test(arg)) marcarDirective(p.exp, 'mostrar', `:${arg}`, 'c', sentido);
                        else if (ATRIBUTOS_LISTA.test(arg)) marcarDirective(p.exp, 'mapa', `:${arg}`, 'c');
                        else if (/^(inputmode|autocomplete|thumb-label|hide-details|class|style|key|ref|is|color|bg-color|icon|.*-icon|variant|density|size|rounded|elevation|to|href|src|id|type|width|height|max-width|min-width|location|transition|model-value|value|loading|disabled|readonly|cols|sm|md|lg|xl|theme|data-.*)$/.test(arg)) continue;
                        else marcarDirective(p.exp, 'generico', `:${arg}`, 'c');
                    } else if (p.name === 'on') {
                        marcarDirective(p.exp, 'generico', `@${p.arg?.content ?? ''}`, 'c');
                    } else if (p.name === 'text') {
                        marcarDirective(p.exp, 'mostrar', 'v-text', 'c', sentido);
                    } else if (p.name === 'tooltip') {
                        marcarDirective(p.exp, 'mostrar', 'v-tooltip', 'c', sentido);
                    } else if (p.name === 'html') {
                        marcarDirective(p.exp, 'mostrar', 'v-html', 'c');
                    } else {
                        marcarDirective(p.exp, 'generico', `v-${p.name}`, 'c');
                    }
                }
            }
            recorrerHijos(n, sinTexto, sentido);
        } else if (n.type === 0) { // ROOT
            recorrerHijos(n, dentroSinTexto, sentidoPadre);
        } else if (n.type === 9) { // IF (por si el AST viene transformado)
            n.branches.forEach((b) => recorrerHijos(b, dentroSinTexto, sentidoPadre));
        } else if (n.type === 11) {
            recorrerHijos(n, dentroSinTexto, sentidoPadre);
        }
    }

    function recorrerHijos(n, sinTexto, sentido) {
        const ch = hijos(n);
        // ¿El elemento mezcla texto con etiquetas en línea? (frase partida por HTML)
        const conTexto = ch.some((c) => c.type === 2 && LETRA.test(c.content));
        const conEnLinea = ch.some((c) => c.type === 1 && ETIQUETAS_EN_LINEA.has(c.tag)
            && (c.tag === 'br' || c.children.some((g) => (g.type === 2 && LETRA.test(g.content)) || g.type === 5)));
        const mezclaHtml = conTexto && conEnLinea;
        if (mezclaHtml && !sinTexto) stats.elementosMezclaHtml++;

        // Corridas de TEXTO + {{ }} consecutivos (los comentarios no cortan la corrida).
        let corrida = [];
        const cerrar = () => {
            if (corrida.length) procesarCorrida(corrida, sinTexto, mezclaHtml, n, sentido);
            corrida = [];
        };
        for (const c of ch) {
            if (c.type === 2 || c.type === 5) corrida.push(c);
            else if (c.type === 3) continue;
            else { cerrar(); visitar(c, sinTexto, sentido); }
        }
        cerrar();
    }

    function procesarCorrida(nodos, sinTexto, mezclaHtml, padre, sentido) {
        const interps = nodos.filter((x) => x.type === 5);
        for (const i of interps) {
            stats.interpolaciones++;
            const c = i.content?.content ?? '';
            if (!/['"`]/.test(c)) stats.interpolacionesSinLiteral++;
            marcarDirective(i.content, 'mostrar', '{{ }}', 'c', sinTexto ? undefined : sentido);
        }
        if (sinTexto) return;
        const textos = nodos.filter((x) => x.type === 2 && LETRA.test(x.content));
        if (!textos.length) return;
        let texto = '';
        let k = 0;
        const args = [];
        for (const x of nodos) {
            if (x.type === 2) texto += x.content;
            else { texto += `{${k++}}`; args.push(normalizar(x.content?.content ?? '')); }
        }
        const t = normalizar(texto);
        const soloTexto = normalizar(t.replace(/\{\d+\}/g, ' '));
        if (!LETRA.test(soloTexto)) return;
        if (pareceCodigo(soloTexto) && !MARCA_FUERTE.test(soloTexto) && !/\s/.test(soloTexto)) {
            stats.textoDescartadoCodigo++;
            return;
        }
        const marcas = new Set();
        if (k > 0) marcas.add('interpolado');
        if (mezclaHtml) marcas.add('html');
        if (args.some((a) => /(===|!==|==|!=|>|<=?)\s*1\b/.test(a) && /['"`]/.test(a))) {
            marcas.add('plural');
            stats.casosPlural.add(`${archivo}:${textos[0].loc.start.line}`);
        }
        const primero = textos[0];
        // la línea del primer carácter visible del texto (la misma que calcula compilar/plantilla.js)
        const fuente = primero.loc.source;
        const off = fuente.search(/\S/);
        const antes = fuente.slice(0, Math.max(off, 0));
        const saltos = (antes.match(/\n/g) || []).length;
        const linea = lineaDeTexto(primero);
        const columna = saltos ? antes.length - antes.lastIndexOf('\n') : primero.loc.start.column + off;
        emitir({
            texto: t, linea, columna, tipo: 'a', contexto: padre.tag ?? '(raíz)', marcas, sentido,
            ...(args.length ? { args } : {}),
        });
    }

    visitar(ast, false, undefined);
}

// ---------------------------------------------------------------------------------------------
// Recorrido de archivos

// Traducción que verá el usuario de un archivo: la del diccionario del área del archivo o la de «comun» (los únicos
// cargados al pintarlo; los archivos EXCLUIDOS solo cuentan con «comun»). Desde el 10-dic-2026 las traducciones viven
// en resources/js/i18n/interfaz/diccionarios (antes, phraseTranslations de i18n/config.js).
// Con contexto (`sentido`), primero el bloque '@contexto' del área y el de «comun», y luego la traducción general (el
// mismo orden que index.js).
export function traduccionVista(porIdioma, lang, t, archivo, sentido) {
    const dic = porIdioma[lang] ?? {};
    const area = EXCLUIDOS.has(archivo) ? null : archivoDeArea(areaDe(archivo));
    const texto = (x) => (typeof x === 'string' && x ? x : null);
    if (sentido) {
        const propia = texto(area && dic[area]?.[`@${sentido}`]?.[t]) || texto(dic[AREA_COMUN]?.[`@${sentido}`]?.[t]);
        if (propia) return propia;
    }
    return texto(area && dic[area]?.[t]) || texto(dic[AREA_COMUN]?.[t]) || null;
}

async function cargarTraducciones() {
    const { porIdioma } = await leerDiccionarios();
    const buscar = (lang) => (t, archivo, sentido) => traduccionVista(porIdioma, lang, t, archivo, sentido);
    return { ja: buscar('ja'), en: buscar('en'), porIdioma };
}

// Llaves de los diccionarios ja (todas las áreas), con las de los bloques '@contexto'.
function frasesConfig(porIdioma) {
    const ja = new Set();
    for (const dic of Object.values(porIdioma.ja ?? {})) {
        for (const [k, v] of Object.entries(dic)) {
            if (typeof v === 'string') ja.add(k);
            else if (v && typeof v === 'object' && k.startsWith('@')) for (const f of Object.keys(v)) ja.add(f);
        }
    }
    return { ja: [...ja] };
}

function statsVacias() {
    return {
        archivosVue: 0, archivosJs: 0, archivosConError: [], directivas: 0, vHtml: 0, interpolaciones: 0,
        interpolacionesSinLiteral: 0, expresionesSinParsear: 0, elementosMezclaHtml: 0, textoDescartadoCodigo: 0,
        atributosEstaticos: {}, casosPlural: new Set(), fragmentosPlural: { n: 0 },
        archivosConTr: new Set(), archivosConT: new Set(), archivosConUseT: new Set(), lineasConTr: 0,
    };
}

// Textos de un archivo (`archivo`: ruta relativa a la raíz, con «/»). `traducir(texto, archivo, contexto)` da la
// traducción japonesa que verá el usuario (o null).
function extraerArchivo(archivo, src, entradas, stats, traducir) {
    const area = areaDe(archivo);
    const grupo = grupoDe(archivo);
    const emitir = (e) => {
        const marcas = [...e.marcas].sort();
        const sinArgs = normalizar(e.texto.replace(/\{\d+\}/g, ' '));
        const sentido = e.sentido && NOMBRE_DE_CONTEXTO.test(e.sentido) ? e.sentido : undefined;
        const ja = traducir(e.texto, archivo, sentido);
        entradas.push({
            texto: e.texto,
            archivo,
            linea: e.linea,
            columna: e.columna,
            tipo: e.tipo,
            area,
            grupo,
            contexto: e.contexto || '',
            idioma: idiomaDe(sinArgs || e.texto),
            ...(marcas.length ? { marcas } : {}),
            ...(e.args ? { args: e.args } : {}),
            ...(sentido ? { ctx: sentido } : {}),
            ...(ja ? { ja } : {}),
        });
    };

    // uso actual de tr( / t( / useT
    if (/\btr\(/.test(src)) { stats.archivosConTr.add(archivo); stats.lineasConTr += src.split('\n').filter((l) => /\btr\(/.test(l)).length; }
    if (/(^|[^.\w$])t\(\s*['"`]/m.test(src)) stats.archivosConT.add(archivo);
    if (/\buseT\b|\btFor\b/.test(src)) stats.archivosConUseT.add(archivo);

    if (archivo.endsWith('.vue')) {
        stats.archivosVue++;
        const { descriptor, errors } = parseSfc(src, { filename: archivo, ignoreEmpty: false });
        if (errors.length) stats.archivosConError.push(`${archivo} (sfc: ${errors.length})`);
        const lang = descriptor.scriptSetup?.lang || descriptor.script?.lang || 'js';
        if (descriptor.template?.ast) recorrerPlantilla(descriptor.template.ast, archivo, lang, emitir, stats);
        for (const bloque of [descriptor.script, descriptor.scriptSetup]) {
            if (!bloque) continue;
            const ast = parsearPrograma(bloque.content, bloque.lang);
            if (!ast) { stats.archivosConError.push(`${archivo} (script)`); continue; }
            const linea0 = bloque.loc.start.line - 1;
            const ctxStats = { ...stats, archivo, desfase: linea0 };
            recorrerJs(ast.program, {}, (t, nodo, ctx) => {
                emitir({ texto: t, linea: linea0 + nodo.loc.start.line, columna: nodo.loc.start.column + 1, tipo: 'd', contexto: ctx.via, marcas: ctx.marcas, sentido: ctx.sentido });
            }, ctxStats);
        }
    } else {
        stats.archivosJs++;
        const ast = parsearPrograma(src, archivo.endsWith('.ts') ? 'ts' : 'js');
        if (!ast) { stats.archivosConError.push(`${archivo} (js)`); return; }
        const ctxStats = { ...stats, archivo, desfase: 0 };
        recorrerJs(ast.program, {}, (t, nodo, ctx) => {
            emitir({ texto: t, linea: nodo.loc.start.line, columna: nodo.loc.start.column + 1, tipo: 'd', contexto: ctx.via, marcas: ctx.marcas, sentido: ctx.sentido });
        }, ctxStats);
    }
}

// Textos de una fuente suelta, sin traducciones (para las pruebas de tests/js/i18nHerramientas.test.mjs).
export function textosDeFuente(archivo, fuente) {
    const entradas = [];
    extraerArchivo(archivo, fuente, entradas, statsVacias(), () => null);
    return entradas;
}

// Recorre resources/js y devuelve los textos (sin escribir nada). Lo usan main() y las herramientas de tools/i18n.
export async function extraerTextos() {
    const archivos = listarArchivos(DIR_JS);
    const trad = await cargarTraducciones();
    const entradas = [];
    const stats = statsVacias();
    for (const abs of archivos) extraerArchivo(rel(abs), fs.readFileSync(abs, 'utf8'), entradas, stats, trad.ja);

    // Orden estable: archivo, línea, columna, tipo, texto.
    entradas.sort((a, b) => cmp(a.archivo, b.archivo) || a.linea - b.linea || a.columna - b.columna || cmp(a.tipo, b.tipo) || cmp(a.texto, b.texto));
    // Una misma cadena en el mismo lugar solo una vez.
    const vistas = new Set();
    const finales = entradas.filter((e) => {
        const k = `${e.archivo}:${e.linea}:${e.columna}:${e.texto}`;
        if (vistas.has(k)) return false;
        vistas.add(k);
        return true;
    });

    return { finales, stats, archivos, porIdioma: trad.porIdioma };
}

async function main() {
    const { finales, stats, archivos, porIdioma } = await extraerTextos();
    const frases = frasesConfig(porIdioma);
    const resumen = resumir(finales, stats, frases, archivos.length);
    const catalogo = {
        version: VERSION,
        descripcion: 'Textos de interfaz del EMR en resources/js (sin i18n/). Generado por tools/i18n/extraer.mjs; no editar a mano.',
        tipos: {
            a: 'texto estático del <template> (los {{ }} vecinos quedan como {0}, {1}…; su código en args)',
            b: 'atributo estático de texto',
            c: 'cadena literal dentro de una interpolación, atributo dinámico o directiva',
            d: 'cadena del <script> o de un .js que se muestra al usuario',
        },
        marcas: {
            interpolado: 'el texto lleva huecos {n} (interpolación de Vue o ${} de JavaScript)',
            html: 'frase partida por etiquetas en línea o con HTML dentro de la cadena',
            plural: 'forma singular/plural elegida por una condición sobre 1',
            concatenado: 'cadena unida con + a valores no literales',
            envuelto_tr: 'ya pasa por tr() (useLocale, i18n/config.js o i18n/interfaz), tr`…`, trEn(), trPlural() o <TrFrase>',
        },
        ctx: 'contexto con el que se busca la traducción (v-contexto en la plantilla, trEn o trPlural con contexto)',
        totales: resumen.totales,
        textos: finales,
    };
    fs.writeFileSync(SALIDA, serializar(catalogo));

    const servidor = medirServidor(RAIZ);
    escribirResumen(resumen, stats, servidor);
    process.stdout.write(`catalogo.json: ${finales.length} textos, ${resumen.totales.unicos} únicos, ${archivos.length} archivos recorridos.\n`);
    if (stats.archivosConError.length) process.stdout.write(`Archivos con avisos del analizador: ${stats.archivosConError.length}\n`);
}

// JSON estable y legible: una entrada por renglón.
function serializar(c) {
    const { textos, ...cabeza } = c;
    const cab = JSON.stringify(cabeza, null, 2).replace(/\n}$/, '');
    return `${cab},\n  "textos": [\n${textos.map((t) => `    ${JSON.stringify(t)}`).join(',\n')}\n  ]\n}\n`;
}

// ---------------------------------------------------------------------------------------------
// Resumen

function contar(arr, f) {
    const m = new Map();
    for (const x of arr) { const k = f(x); m.set(k, (m.get(k) || 0) + 1); }
    return m;
}

function resumir(textos, stats, frases, nArchivos) {
    const unicos = new Set(textos.map((t) => t.texto));
    const unicosEs = new Set(textos.filter((t) => t.idioma === 'es').map((t) => t.texto));
    const porTipo = contar(textos, (t) => t.tipo);
    const unicosPorTipo = {};
    for (const tp of ['a', 'b', 'c', 'd']) unicosPorTipo[tp] = new Set(textos.filter((t) => t.tipo === tp).map((t) => t.texto)).size;
    const porIdioma = contar(textos, (t) => t.idioma);
    const conJa = new Set(textos.filter((t) => t.ja).map((t) => t.texto));
    const frasesJaEnCodigo = frases.ja.filter((f) => unicos.has(f));
    const marcas = {};
    for (const t of textos) for (const m of t.marcas ?? []) marcas[m] = (marcas[m] || 0) + 1;
    const archivosConTexto = new Set(textos.map((t) => t.archivo));
    return {
        nArchivos,
        totales: {
            textos: textos.length,
            unicos: unicos.size,
            unicos_idioma_es: unicosEs.size,
            por_tipo: Object.fromEntries(['a', 'b', 'c', 'd'].map((k) => [k, porTipo.get(k) || 0])),
            unicos_por_tipo: unicosPorTipo,
            por_idioma: Object.fromEntries([...porIdioma].sort((a, b) => cmp(a[0], b[0]))),
            por_marca: Object.fromEntries(Object.entries(marcas).sort((a, b) => cmp(a[0], b[0]))),
            unicos_con_ja: conJa.size,
            archivos_recorridos: nArchivos,
            archivos_con_texto: archivosConTexto.size,
        },
        textos,
        unicos,
        frases,
        frasesJaEnCodigo,
    };
}

function tabla(cab, filas) {
    return [`| ${cab.join(' | ')} |`, `|${cab.map((_, i) => (i === 0 ? '---' : '---:')).join('|')}|`, ...filas.map((f) => `| ${f.join(' | ')} |`)].join('\n');
}

function n(x) {
    return x.toLocaleString('en-US');
}

function pct(a, b) {
    return b ? `${((100 * a) / b).toFixed(1)} %` : '0 %';
}

function escMd(s) {
    return s.replace(/\|/g, '\\|').replace(/`/g, "'");
}

function escribirResumen(r, stats, servidor) {
    const T = r.totales;
    const L = [];
    L.push(`Generado por \`node tools/i18n/extraer.mjs\` (versión ${VERSION} del extractor). Archivos recorridos: ${n(r.nArchivos)} ` +
        `(${stats.archivosVue} .vue y ${stats.archivosJs} .js de \`resources/js\`, sin \`i18n/\`); con al menos un texto: ${n(T.archivos_con_texto)}.`);
    L.push('');
    L.push('### Totales');
    L.push('');
    L.push(tabla(['Medida', 'Valor'], [
        ['Textos (cada aparición en el código)', n(T.textos)],
        ['Textos únicos (misma cadena exacta)', n(T.unicos)],
        ['Únicos clasificados como español', n(T.unicos_idioma_es)],
        ['Apariciones por idioma probable', Object.entries(T.por_idioma).map(([k, v]) => `${k}: ${n(v)}`).join(' · ')],
        ['Únicos con traducción japonesa (diccionarios de `i18n/interfaz`, área del archivo o `comun`)', `${n(T.unicos_con_ja)} de ${n(T.unicos)} (${pct(T.unicos_con_ja, T.unicos)})`],
        ['Llaves de los diccionarios ja que aparecen tal cual en el catálogo', `${r.frasesJaEnCodigo.length} de ${r.frases.ja.length}`],
    ]));
    L.push('');
    const faltan = r.frases.ja.filter((f) => !r.unicos.has(f));
    L.push(`Llaves de los diccionarios ja que no aparecen como literal en el código (cada una está justificada en \`tools/i18n/llaves-sin-codigo.json\`): ${faltan.map((f) => `«${f}»`).join(', ') || 'ninguna'}.`);
    L.push('');
    L.push('### Por tipo');
    L.push('');
    const nombres = { a: 'a, texto estático del template', b: 'b, atributo estático de texto', c: 'c, literal en interpolación o atributo dinámico', d: 'd, cadena del script mostrada' };
    L.push(tabla(['Tipo', 'Apariciones', '% del total', 'Únicos'], ['a', 'b', 'c', 'd'].map((k) => [nombres[k], n(T.por_tipo[k]), pct(T.por_tipo[k], T.textos), n(T.unicos_por_tipo[k])])));
    const ab = T.por_tipo.a + T.por_tipo.b;
    const abSinMarca = r.textos.filter((t) => (t.tipo === 'a' || t.tipo === 'b') && !(t.marcas ?? []).some((m) => m === 'interpolado' || m === 'html')).length;
    L.push('');
    L.push(`Tipos a + b: ${n(ab)} de ${n(T.textos)} (${pct(ab, T.textos)}). De ellos, sin huecos \`{n}\` ni HTML partido: ${n(abSinMarca)} (${pct(abSinMarca, T.textos)} del total).`);
    L.push('');
    L.push('### Por grupo de usuarios');
    L.push('');
    const porGrupo = contar(r.textos, (t) => t.grupo);
    L.push(tabla(['Grupo', 'Apariciones', 'Únicos'], [...porGrupo].sort((a, b) => b[1] - a[1]).map(([g, c]) => [g, n(c), n(new Set(r.textos.filter((t) => t.grupo === g).map((t) => t.texto)).size)])));
    L.push('');
    L.push('`paciente` = `Pages/V2/PatientPortal`, `Pages/V2/Portal` y `Pages/Public`; `admin` = `Pages/V2/Admin` y `Components/V2/Admin`; el resto es `medico`.');
    L.push('');
    L.push('### Por área');
    L.push('');
    const areas = [...contar(r.textos, (t) => t.area)].sort((a, b) => b[1] - a[1] || cmp(a[0], b[0]));
    L.push(tabla(['Área', 'Archivos', 'Total', 'a', 'b', 'c', 'd', 'Únicos'], areas.map(([a, c]) => {
        const x = r.textos.filter((t) => t.area === a);
        const pt = contar(x, (t) => t.tipo);
        return [a, n(new Set(x.map((t) => t.archivo)).size), n(c), ...['a', 'b', 'c', 'd'].map((k) => n(pt.get(k) || 0)), n(new Set(x.map((t) => t.texto)).size)];
    })));
    L.push('');
    L.push('### Los 25 archivos con más textos');
    L.push('');
    const arch = [...contar(r.textos, (t) => t.archivo)].sort((a, b) => b[1] - a[1] || cmp(a[0], b[0])).slice(0, 25);
    L.push(tabla(['#', 'Archivo', 'Textos', 'a', 'b', 'c', 'd'], arch.map(([f, c], i) => {
        const pt = contar(r.textos.filter((t) => t.archivo === f), (t) => t.tipo);
        return [String(i + 1), `\`${f.replace(/^resources\/js\//, '')}\``, n(c), ...['a', 'b', 'c', 'd'].map((k) => n(pt.get(k) || 0))];
    })));
    L.push('');
    L.push('### Textos repetidos más frecuentes');
    L.push('');
    const rep = [...contar(r.textos, (t) => t.texto)].sort((a, b) => b[1] - a[1] || cmp(a[0], b[0])).slice(0, 40);
    L.push(tabla(['Texto', 'Veces', 'Archivos', '¿Tiene ja?'], rep.map(([t, c]) => [
        `${escMd(t.length > 60 ? `${t.slice(0, 57)}...` : t)}`, n(c), n(new Set(r.textos.filter((x) => x.texto === t).map((x) => x.archivo)).size),
        r.textos.find((x) => x.texto === t && x.ja) ? 'sí' : 'no',
    ])));
    const masDeUna = [...contar(r.textos, (t) => t.texto)].filter(([, c]) => c > 1);
    L.push('');
    L.push(`Únicos que aparecen más de una vez: ${n(masDeUna.length)}; cubren ${n(masDeUna.reduce((s, [, c]) => s + c, 0))} apariciones.`);
    L.push('');
    L.push('### Casos difíciles (conteos)');
    L.push('');
    const M = T.por_marca;
    L.push(tabla(['Caso', 'Cuántos', 'Cómo se midió'], [
        ['Texto partido por interpolaciones (`{n}`)', n(M.interpolado || 0), 'marca `interpolado`: corrida de texto con `{{ }}` o plantilla JS con `${}`'],
        ['Frase partida por HTML en línea o HTML dentro de la cadena', n(M.html || 0), `marca \`html\`; elementos del template que mezclan texto con <strong>, <a>, <br>…: ${n(stats.elementosMezclaHtml)}`],
        ['Plurales armados a mano', `${n(stats.casosPlural.size)} lugares`, `condición sobre 1 que elige cadenas, o sufijo \`'s'\`/\`'es'\` condicionado; textos marcados \`plural\`: ${n(M.plural || 0)}; sufijos sueltos (\`'s'\`, \`'es'\`) que no entran al catálogo: ${n(stats.fragmentosPlural.n)}`],
        ['Concatenaciones con `+`', n(M.concatenado || 0), 'marca `concatenado`: literal unido con + a algo que no es literal'],
        ['Ya envueltos en `tr()`', n(M.envuelto_tr || 0), 'marca `envuelto_tr`'],
        ['`v-html` en plantillas', n(stats.vHtml), 'directivas `v-html` (el texto sale de una variable o del servidor)'],
        ['Interpolaciones `{{ }}` sin ningún literal', `${n(stats.interpolacionesSinLiteral)} de ${n(stats.interpolaciones)}`, 'pintan datos, props o computadas: su texto viene de la base, de catálogos o de otra parte del código'],
    ]));
    L.push('');
    L.push('### Uso actual de las funciones de idioma');
    L.push('');
    L.push(`- Archivos que llaman \`tr(\`: ${stats.archivosConTr.size} (${n(stats.lineasConTr)} renglones con la llamada): ${[...stats.archivosConTr].sort().map((f) => `\`${f.replace(/^resources\/js\//, '')}\``).join(', ')}.`);
    L.push(`- Archivos que llaman \`t('…')\` con llave literal: ${stats.archivosConT.size}: ${[...stats.archivosConT].sort().map((f) => `\`${f.replace(/^resources\/js\//, '')}\``).join(', ')}.`);
    L.push(`- Archivos que usan \`useT\`/\`tFor\` (diccionario del portal): ${stats.archivosConUseT.size}: ${[...stats.archivosConUseT].sort().map((f) => `\`${f.replace(/^resources\/js\//, '')}\``).join(', ')}.`);
    L.push('');
    L.push('### Atributos estáticos de texto encontrados (tipo b)');
    L.push('');
    L.push(Object.entries(stats.atributosEstaticos).sort((a, b) => b[1] - a[1] || cmp(a[0], b[0])).map(([k, v]) => `\`${k}\` ${n(v)}`).join(' · '));
    L.push('');
    L.push('### Avisos del analizador');
    L.push('');
    L.push(`- Expresiones del template que Babel no pudo leer: ${stats.expresionesSinParsear}.`);
    L.push(`- Archivos con avisos: ${stats.archivosConError.length ? stats.archivosConError.map((x) => `\`${x}\``).join(', ') : 'ninguno'}.`);
    L.push(`- Textos del template descartados por parecer código (una sola pieza tipo \`mdi-x\`, \`a_b\`): ${n(stats.textoDescartadoCodigo)}.`);
    L.push('');
    L.push('### Servidor (aproximado)');
    L.push('');
    L.push(servidor);

    const auto = L.join('\n');
    let doc = fs.existsSync(RESUMEN) ? fs.readFileSync(RESUMEN, 'utf8') : '<!-- AUTO-INICIO -->\n<!-- AUTO-FIN -->\n';
    doc = doc.replace(/<!-- AUTO-INICIO -->[\s\S]*<!-- AUTO-FIN -->/, `<!-- AUTO-INICIO -->\n${auto}\n<!-- AUTO-FIN -->`);
    fs.writeFileSync(RESUMEN, doc);
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) main().catch((e) => {
    console.error(e);
    process.exit(1);
});
