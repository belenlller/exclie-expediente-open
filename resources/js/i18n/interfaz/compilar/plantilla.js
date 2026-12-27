// Transformación de plantillas de Vue para el idioma de la interfaz.
//
// Se registra como `compilerOptions.nodeTransforms` de @vitejs/plugin-vue (vite.config.js). Actúa una sola vez por
// plantilla, sobre la raíz y antes de que Vue procese nada, y SOLO sobre los textos cuya llave tiene traducción en
// algún diccionario; una plantilla sin textos traducidos se compila exactamente igual que antes.
//
// Qué reescribe (la llave se calcula igual que en el catálogo, compilar/reglas.js):
//   a) texto de la plantilla, con sus {{ }} vecinos:   Guardar          → {{ __exT(" Guardar ") }}
//                                                      Paciente {{ i }} → {{ __exT(["Paciente ", ""], [(i)]) }}
//   b) atributo estático de texto:                     label="Nombre"   → :label="__exT(&quot;Nombre&quot;)"
//   c) cadena literal que se muestra tal cual dentro de {{ }}, de un atributo de texto (:label, :title…), de v-text
//      o de v-tooltip: la hoja de un ?:, ||, ?? o + ('Guardar' → __exT('Guardar'); `${n} años` → __exT`${n} años`).
// En español __exT devuelve exactamente lo mismo que habría pintado la plantilla original (index.js).
//
// Contexto: `v-contexto:<nombre>` en un elemento hace que sus textos y los de todo lo que tiene adentro busquen primero
// la traducción del bloque '@<nombre>' del diccionario (index.js). La directiva se quita siempre, también en las
// áreas sin diccionario, así que nunca llega al navegador. Un texto con traducción en ese contexto se envuelve con
// __exTEn('<nombre>')(…) en vez de __exT(…); los demás, igual que sin contexto.
//
// El compilador antepone `_ctx.` a __exT como a cualquier nombre desconocido; compilar/vite.js lo cambia por la
// función importada del módulo de ejecución (así no depende de la instancia de la aplicación).
import { babelParse, MagicString } from 'vue/compiler-sfc';
import {
    DIRECTIVA_CONTEXTO, ETIQUETAS_SIN_TEXTO, ETIQUETAS_CON_DATO, EXCLUIDOS, LETRA, NOMBRE_DE_CONTEXTO, corridaDePlantilla,
    esAtributoDeTexto, lineaDeTexto, normalizar,
} from './reglas.js';

const ROOT = 0;
const ELEMENT = 1;
const TEXT = 2;
const COMMENT = 3;
const SIMPLE_EXPRESSION = 4;
const INTERPOLATION = 5;
const ATTRIBUTE = 6;
const DIRECTIVE = 7;

// Directivas cuyo valor se muestra tal cual.
const DIRECTIVAS_DE_TEXTO = new Set(['text', 'tooltip']);

function expresion(contenido, loc) {
    return { type: SIMPLE_EXPRESSION, loc, content: contenido, isStatic: false, constType: 0, ast: undefined };
}

function parsear(fuente) {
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

function llaveDePlantillaJs(n) {
    let s = '';
    n.quasis.forEach((q, i) => {
        s += q.value.cooked ?? q.value.raw;
        if (i < n.expressions.length) s += `{${i}}`;
    });
    return normalizar(s);
}

// Hojas que se muestran tal cual: el valor de toda la expresión es una de ellas.
function hojas(n, visitar) {
    if (!n) return;
    switch (n.type) {
        case 'StringLiteral':
            visitar(n);
            return;
        case 'TemplateLiteral':
            visitar(n);
            n.expressions.forEach((e) => hojas(e, visitar));
            return;
        case 'ConditionalExpression':
            hojas(n.consequent, visitar);
            hojas(n.alternate, visitar);
            return;
        case 'LogicalExpression':
            if (n.operator !== '&&') hojas(n.left, visitar);
            hojas(n.right, visitar);
            return;
        case 'BinaryExpression':
            if (n.operator === '+') {
                hojas(n.left, visitar);
                hojas(n.right, visitar);
            }
            return;
        case 'SequenceExpression':
            hojas(n.expressions[n.expressions.length - 1], visitar);
            return;
        case 'TSAsExpression':
        case 'TSSatisfiesExpression':
        case 'TSNonNullExpression':
        case 'TypeCastExpression':
            hojas(n.expression, visitar);
            return;
        default:
    }
}

// Quita `v-contexto:<nombre>` de un elemento y devuelve el nombre (o null si no la tiene). Una directiva mal escrita
// detiene la compilación: sin nombre, con nombre dinámico o con valor.
function quitarContexto(el, archivo) {
    let nombre = null;
    el.props = el.props.filter((p) => {
        if (p.type !== DIRECTIVE || p.name !== DIRECTIVA_CONTEXTO) return true;
        const arg = p.arg && p.arg.type === SIMPLE_EXPRESSION && p.arg.isStatic ? p.arg.content : '';
        if (!NOMBRE_DE_CONTEXTO.test(arg) || p.exp || (p.modifiers?.length ?? 0) > 0) {
            throw new Error(`${archivo}:${p.loc.start.line}: «${p.loc.source}» no es válido; se escribe v-contexto:<nombre> (minúsculas, números y guiones, sin valor)`);
        }
        nombre = arg;
        return false;
    });
    return nombre;
}

// `llavesDe(rutaRelativa)` da el conjunto de llaves que se pueden envolver en ese archivo: las del diccionario de su
// área y las de «comun» (las únicas que el navegador tendrá cargadas al pintarlo), con las de contexto en
// `.contextos` (Map(contexto → Set), compilar/diccionarios.js). `alAplicar(llave, tipo, archivo, { linea, contexto })`
// avisa de cada texto envuelto (lo usan las herramientas y las pruebas): `linea` es la misma que registra el catálogo.
export function crearTransformador({ llavesDe, relativa, alAplicar: avisar = null }) {
    let llaves = new Set();
    let archivoActual = '';
    const alAplicar = avisar ? (llave, tipo, extra) => avisar(llave, tipo, archivoActual, extra) : null;

    // ¿Con qué función se envuelve `llave` dentro del contexto `ctx`? null si no tiene traducción.
    function envoltura(llave, ctx) {
        if (ctx && llaves.contextos?.get(ctx)?.has(llave)) return `__exTEn(${JSON.stringify(ctx)})`;
        return llaves.has(llave) ? '__exT' : null;
    }
    const contextoDe = (f) => (f === '__exT' ? undefined : JSON.parse(f.slice('__exTEn('.length, -1)));

    // Envuelve las hojas con llave traducida. `linea0` es el renglón donde empieza la expresión. Devuelve la fuente nueva
    // (o la misma si no cambió nada).
    function envolverHojas(fuente, ctx, linea0) {
        if (!fuente || !/['"`]/.test(fuente)) return fuente;
        const ast = parsear(fuente);
        if (!ast) return fuente;
        const s = new MagicString(fuente);
        let cambio = false;
        hojas(ast, (n) => {
            const ini = n.start - 1;
            const fin = n.end - 1;
            const llave = n.type === 'StringLiteral' ? normalizar(n.value) : llaveDePlantillaJs(n);
            const f = envoltura(llave, ctx);
            if (!f) return;
            if (n.type === 'TemplateLiteral' && n.expressions.length > 0) {
                s.prependLeft(ini, f);
            } else {
                s.prependLeft(ini, `${f}(`);
                s.appendRight(fin, ')');
            }
            alAplicar?.(llave, 'c', { linea: linea0 + n.loc.start.line - 1, contexto: contextoDe(f) });
            cambio = true;
        });
        return cambio ? s.toString() : fuente;
    }

    function cambiarExpresion(exp, ctx) {
        if (!exp || exp.type !== SIMPLE_EXPRESSION || exp.isStatic) return;
        const nueva = envolverHojas(exp.content, ctx, exp.loc?.start.line ?? 0);
        if (nueva !== exp.content) {
            exp.content = nueva;
            exp.ast = undefined; // Vue vuelve a leer la expresión ya envuelta
        }
    }

    function atributos(el, ctx) {
        el.props = el.props.map((p) => {
            if (p.type === ATTRIBUTE) {
                if (!p.value || !esAtributoDeTexto(p.name)) return p;
                const llave = normalizar(p.value.content);
                const f = llave ? envoltura(llave, ctx) : null;
                if (!f) return p;
                alAplicar?.(llave, 'b', { linea: p.value.loc.start.line, contexto: contextoDe(f) });
                return {
                    type: DIRECTIVE,
                    name: 'bind',
                    rawName: `:${p.name}`,
                    exp: expresion(`${f}(${JSON.stringify(p.value.content)})`, p.value.loc),
                    arg: { type: SIMPLE_EXPRESSION, loc: p.nameLoc ?? p.loc, content: p.name, isStatic: true, constType: 3 },
                    modifiers: [],
                    loc: p.loc,
                };
            }
            if (p.type === DIRECTIVE) {
                const arg = p.arg && p.arg.type === SIMPLE_EXPRESSION && p.arg.isStatic ? p.arg.content : '';
                if ((p.name === 'bind' && arg && esAtributoDeTexto(arg)) || DIRECTIVAS_DE_TEXTO.has(p.name)) {
                    cambiarExpresion(p.exp, ctx);
                }
            }
            return p;
        });
    }

    function hijos(padre, sinTexto, ctx) {
        const lista = padre.children;
        const salida = [];
        let i = 0;
        while (i < lista.length) {
            const n = lista[i];
            if (n.type !== TEXT && n.type !== INTERPOLATION) {
                if (n.type === ELEMENT) elemento(n, sinTexto, ctx);
                salida.push(n);
                i++;
                continue;
            }
            // Corrida de textos e interpolaciones (los comentarios no la cortan, igual que en el catálogo).
            let j = i;
            const nodos = [];
            while (j < lista.length && [TEXT, INTERPOLATION, COMMENT].includes(lista[j].type)) {
                if (lista[j].type !== COMMENT) nodos.push(lista[j]);
                j++;
            }
            // Los comentarios del final no son parte de la corrida.
            while (j > i && lista[j - 1].type === COMMENT) j--;
            const tramo = lista.slice(i, j);
            const corrida = sinTexto ? null : corridaDePlantilla(nodos);
            const f = corrida ? envoltura(corrida.llave, ctx) : null;
            if (f) {
                const conTexto = nodos.find((x) => x.type === TEXT && LETRA.test(x.content));
                alAplicar?.(corrida.llave, 'a', { linea: lineaDeTexto(conTexto), contexto: contextoDe(f) });
                const interpolaciones = nodos.filter((x) => x.type === INTERPOLATION);
                const loc = { start: tramo[0].loc.start, end: tramo[tramo.length - 1].loc.end, source: tramo.map((x) => x.loc.source).join('') };
                const fuente = corrida.args.length === 0
                    ? `${f}(${JSON.stringify(corrida.partes[0])})`
                    : `${f}(${JSON.stringify(corrida.partes)}, [${corrida.args.map((a, k) => `(${envolverHojas(a, ctx, interpolaciones[k]?.content?.loc?.start.line ?? 0)})`).join(', ')}])`;
                salida.push({ type: INTERPOLATION, loc, content: expresion(fuente, loc) });
            } else {
                for (const x of tramo) {
                    if (x.type === INTERPOLATION && !sinTexto) cambiarExpresion(x.content, ctx);
                    salida.push(x);
                }
            }
            i = j;
        }
        padre.children = salida;
    }

    function elemento(el, sinTexto, ctxPadre) {
        const ctx = quitarContexto(el, archivoActual) ?? ctxPadre;
        atributos(el, ctx);
        const sin = sinTexto || ETIQUETAS_SIN_TEXTO.has(el.tag) || ETIQUETAS_CON_DATO.has(el.tag);
        hijos(el, sin, ctx);
    }

    // Área sin llaves: solo se quitan las directivas v-contexto (el resto compila exactamente igual que antes).
    function soloQuitarContextos(n) {
        if (n.type === ELEMENT) quitarContexto(n, archivoActual);
        (n.children || []).forEach(soloQuitarContextos);
    }

    return function traducirPlantilla(node, context) {
        if (node.type !== ROOT) return;
        const rel = relativa(context.filename || '');
        if (!rel || !rel.startsWith('resources/js/') || rel.startsWith('resources/js/i18n/') || EXCLUIDOS.has(rel)) return;
        archivoActual = rel;
        llaves = llavesDe(rel);
        if (!llaves || (llaves.size === 0 && !(llaves.contextos?.size > 0))) {
            soloQuitarContextos(node);
            return;
        }
        hijos(node, false, undefined);
    };
}
