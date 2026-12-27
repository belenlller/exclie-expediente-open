#!/usr/bin/env node
// ¿El cambio a mano en los .vue y .js solo envolvió textos?
//
// Uso, desde la raíz del repositorio:   node tools/i18n/verificar-envolturas.mjs --base <commit o rama>
//
// Para cada archivo de resources/js (fuera de resources/js/i18n) que cambió desde la base, quita de las dos versiones
// los envoltorios tr(…), tr`…`, trEn('x')(…), trEn('x')`…` y las directivas v-contexto, y las compara. Lo que queda
// distinto se lista, salvo lo que solo agrega lo necesario para traducir: los import de useLocale, de TrFrase y de
// tr/trEn/trPlural (con «@/» o con ruta relativa), los nombres tr, trEn y trPlural en `const { … } = useLocale()` (con
// o sin punto y coma), comentarios y renglones vacíos. Si no queda nada, en español el archivo hace lo mismo que antes:
// tr() devuelve en español exactamente lo que recibe (tests/js/i18nInterfaz.test.mjs). Lo que sí queda hay que
// justificarlo uno por uno; los cambios de plural (trPlural en lugar de un sufijo) se listan aparte.
// Avisa además de los errores de sintaxis del archivo nuevo (script, plantilla o .js), que el diff no ve.
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { parse as parseSfc, compileTemplate, babelParse } from 'vue/compiler-sfc';
import { compilar, constantesDe, pintar } from './arnes.mjs';
import { leerDiccionarios, llavesPorArea, crearLlavesDe } from '../../resources/js/i18n/interfaz/compilar/diccionarios.js';
import { areaDe, archivoDeArea } from '../../resources/js/i18n/interfaz/compilar/reglas.js';
import { __exT, __reiniciar, tr, trEn, trPlural } from '../../resources/js/i18n/interfaz/index.js';

const RAIZ = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
const git = (...a) => execFileSync('git', a, { cwd: RAIZ, encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 });

// Quita tr(X) → X y tr`…` → `…`, respetando cadenas, plantillas y paréntesis anidados.
export function desenvolver(src) {
    let out = '';
    let i = 0;
    const esIdent = (c) => /[A-Za-z0-9_$.]/.test(c || '');
    const finDeCadena = (j, q) => {
        for (j++; j < src.length; j++) {
            if (src[j] === '\\') { j++; continue; }
            if (src[j] === q) return j;
            if (q === '`' && src[j] === '$' && src[j + 1] === '{') j = finDeBloque(j + 1, '{', '}');
        }
        return j;
    };
    function finDeBloque(j, abre, cierra) {
        let n = 0;
        for (; j < src.length; j++) {
            const c = src[j];
            if (c === '"' || c === "'" || c === '`') { j = finDeCadena(j, c); continue; }
            if (c === abre) n++;
            else if (c === cierra && --n === 0) return j;
        }
        return j;
    }
    while (i < src.length) {
        if (src.startsWith('tr(', i) && !esIdent(src[i - 1])) {
            const fin = finDeBloque(i + 2, '(', ')');
            out += desenvolver(src.slice(i + 3, fin));
            i = fin + 1;
            continue;
        }
        if (src.startsWith('tr`', i) && !esIdent(src[i - 1])) {
            i += 2;
            continue;
        }
        // trEn('contexto')(X) → X  y  trEn('contexto')`…` → `…`
        if (src.startsWith('trEn(', i) && !esIdent(src[i - 1])) {
            const finCtx = finDeBloque(i + 4, '(', ')');
            let j = finCtx + 1;
            while (/\s/.test(src[j] || '')) j++;
            if (src[j] === '(') {
                const fin = finDeBloque(j, '(', ')');
                out += desenvolver(src.slice(j + 1, fin));
                i = fin + 1;
                continue;
            }
            if (src[j] === '`') {
                i = j;
                continue;
            }
        }
        out += src[i];
        i++;
    }
    return out;
}

// Lo que solo prepara la traducción y no cambia nada en español: se quita de las dos versiones antes de compararlas.
const FUNCIONES_DE_IDIOMA = new Set(['tr', 'trEn', 'trPlural']);
function sinNombresDeIdioma(lista) {
    return lista.split(',').map((x) => x.trim()).filter((x) => x && !FUNCIONES_DE_IDIOMA.has(x.split(':')[0].trim()));
}
export function normalizar(src) {
    return src
        // v-contexto:<nombre> en la plantilla (el compilador la quita siempre)
        .replace(/[ \t]+v-contexto:[a-z0-9-]+(?=[\s/>])/g, '')
        .split('\n')
        .map((l) => {
            // import { useLocale } from '@/composables/useLocale' (o ruta relativa, con o sin .js y ;)
            if (/^\s*import \{ useLocale \} from ['"][^'"]*composables\/useLocale(\.js)?['"];?\s*$/.test(l)) return null;
            if (/^\s*import TrFrase from ['"][^'"]*i18n\/interfaz\/TrFrase(\.js)?['"];?\s*$/.test(l)) return null;
            // import { tr, trEn, trPlural } from '…/i18n/interfaz/index.js'
            let m = /^(\s*import \{)([^}]*)(\} from ['"][^'"]*i18n\/interfaz(\/index(\.js)?)?['"];?\s*)$/.exec(l);
            if (m) {
                const resto = sinNombresDeIdioma(m[2]);
                return resto.length ? `${m[1]} ${resto.join(', ')} ${m[3]}` : null;
            }
            // const { t, tr, trEn } = useLocale()
            m = /^(\s*const \{)([^}]*)(\} = useLocale\(\));?\s*$/.exec(l);
            if (m) {
                const resto = sinNombresDeIdioma(m[2]);
                return resto.length ? `${m[1]} ${resto.join(', ')} ${m[3]}` : null;
            }
            return l;
        })
        .filter((l) => l !== null)
        .join('\n');
}

const PERMITIDOS = [
    /^\s*$/,
    /^\s*\/\//,
    /^\s*<!--.*-->\s*$/,
];

// Un cambio de plural: el renglón nuevo usa trPlural y el viejo armaba la palabra con un sufijo o con dos palabras.
const ES_PLURAL_NUEVO = /\btrPlural\(/;
const ES_PLURAL_VIEJO = /\?\s*'(s|es)'\s*:\s*''|\?\s*''\s*:\s*'(s|es)'|===?\s*1\s*\?|!==?\s*1\s*\?/;

// Errores de sintaxis del archivo nuevo: script, plantilla y .js. Devuelve una lista de mensajes.
export function erroresDeSintaxis(archivo, fuente) {
    const errores = [];
    const leer = (codigo, plugins, donde) => {
        try {
            babelParse(codigo, { sourceType: 'module', plugins });
        } catch (e) {
            errores.push(`${donde}: ${e.message}`);
        }
    };
    if (archivo.endsWith('.js')) {
        leer(fuente, ['jsx'], 'js');
        return errores;
    }
    const { descriptor, errors } = parseSfc(fuente, { filename: archivo, cache: false });
    for (const e of errors) errores.push(`sfc: ${e.message ?? e}`);
    for (const b of [descriptor.script, descriptor.scriptSetup]) {
        if (b) leer(b.content, b.lang === 'ts' ? ['typescript'] : [], b.setup ? 'script setup' : 'script');
    }
    if (descriptor.template && !descriptor.template.src) {
        const lang = descriptor.scriptSetup?.lang || descriptor.script?.lang;
        const r = compileTemplate({
            source: descriptor.template.content, filename: archivo, id: 'verificar',
            compilerOptions: { expressionPlugins: lang === 'ts' ? ['typescript'] : [] },
        });
        for (const e of r.errors) errores.push(`template: ${e.message ?? e}`);
    }
    return errores;
}

export function verificar(base) {
    const archivos = git('diff', '--name-only', base, '--', 'resources/js')
        .split('\n').filter((f) => /\.(vue|js)$/.test(f) && !f.startsWith('resources/js/i18n/'));
    const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'envolturas-'));
    const resultado = [];
    try {
        for (const f of archivos) {
            const antes = path.join(tmp, 'antes');
            const despues = path.join(tmp, 'despues');
            let fuenteBase = '';
            try { fuenteBase = git('show', `${base}:${f}`); } catch { fuenteBase = ''; }
            const nueva = fs.readFileSync(path.join(RAIZ, f), 'utf8');
            fs.writeFileSync(antes, normalizar(desenvolver(fuenteBase))); // los tr() que ya existían tampoco cuentan
            fs.writeFileSync(despues, normalizar(desenvolver(nueva)));
            let diff = '';
            try {
                execFileSync('git', ['diff', '--no-index', '-U0', '--no-color', antes, despues], { encoding: 'utf8' });
            } catch (e) {
                diff = e.stdout ?? '';
            }
            const restos = diff.split('\n')
                .filter((l) => /^[+-]/.test(l) && !/^(\+\+\+|---) /.test(l))
                .filter((l) => !PERMITIDOS.some((re) => re.test(l.slice(1))));
            // Si el archivo cambia un plural por trPlural, los renglones de ese cambio van aparte.
            const hayPlural = restos.some((l) => l.startsWith('+') && ES_PLURAL_NUEVO.test(l));
            const plurales = hayPlural
                ? restos.filter((l) => (l.startsWith('+') && ES_PLURAL_NUEVO.test(l)) || (l.startsWith('-') && ES_PLURAL_VIEJO.test(l)))
                : [];
            resultado.push({
                archivo: f,
                restos: restos.filter((l) => !plurales.includes(l)),
                plurales,
                sintaxis: erroresDeSintaxis(f, nueva),
            });
        }
    } finally {
        fs.rmSync(tmp, { recursive: true, force: true });
    }
    return resultado;
}

// Además, cada plantilla .vue que cambió se pinta en español dos veces con el arnés (tools/i18n/arnes.mjs): la de la base
// tal como se compila hoy en producción y la nueva con la transformación y los diccionarios reales. Deben ser iguales.
// Cada versión se pinta con las constantes literales de su propio <script> (un literal que pasó a una constante con el
// mismo texto pinta igual) y con las dos ramas de cada condición; si solo coinciden con una rama (un plural que quitó
// la condición), se dice así.
export async function pintarIgual(base) {
    __reiniciar();
    const { porIdioma } = await leerDiccionarios();
    const llavesDe = crearLlavesDe(llavesPorArea(porIdioma), { areaDeArchivo: (rel) => archivoDeArea(areaDe(rel)) });
    const archivos = git('diff', '--name-only', base, '--', 'resources/js').split('\n').filter((f) => f.endsWith('.vue'));
    const resultado = [];
    for (const f of archivos) {
        let fuenteBase;
        try { fuenteBase = git('show', `${base}:${f}`); } catch { continue; }
        const abs = path.join(RAIZ, f);
        const fuenteNueva = fs.readFileSync(abs, 'utf8');
        let constantesBase;
        let constantesNuevas;
        try {
            constantesBase = constantesDe(abs, { fuente: fuenteBase });
            constantesNuevas = constantesDe(abs, { fuente: fuenteNueva });
        } catch {
            continue;
        }
        const funciones = { tr, trEn, trPlural };
        // Un componente que devuelve varios nodos (TrFrase) deja marcas de fragmento: en el navegador son nodos de texto
        // vacíos, sin texto ni etiquetas. Se informa aparte si esa es la única diferencia.
        const sinMarcas = (x) => x.replace(/<!--\[-->|<!--\]-->/g, '');
        const comparar = async (ramas) => {
            let antes;
            let despues;
            try {
                antes = compilar(abs, { fuente: fuenteBase, ramas });
                despues = compilar(abs, { fuente: fuenteNueva, llavesDe, ramas });
            } catch (e) {
                return { error: `no compila: ${e.message.slice(0, 160)}` };
            }
            if (antes === null || despues === null) return null;
            const a = await pintar(antes, { exT: __exT, extra: { ...funciones, ...constantesBase } });
            const b = await pintar(despues, { exT: __exT, extra: { ...funciones, ...constantesNuevas } });
            return {
                igual: a === b, igualSinMarcas: sinMarcas(a) === sinMarcas(b),
                error: a.startsWith('ERROR') ? a.slice(0, 120) : (b.startsWith('ERROR') ? b.slice(0, 120) : null),
            };
        };
        const conRamas = await comparar(true);
        if (conRamas === null) continue;
        const sinRamas = conRamas.igualSinMarcas ? conRamas : await comparar(false);
        resultado.push({ archivo: f, ...conRamas, sinRamas: Boolean(sinRamas?.igualSinMarcas) });
    }
    return resultado;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const i = process.argv.indexOf('--base');
    if (i < 0 || !process.argv[i + 1]) {
        process.stderr.write('uso: node tools/i18n/verificar-envolturas.mjs --base <commit o rama>\n');
        process.exit(2);
    }
    let otros = 0;
    const conPlural = new Set();
    for (const { archivo, restos, plurales, sintaxis } of verificar(process.argv[i + 1])) {
        if (sintaxis.length) {
            otros++;
            process.stdout.write(`\nERROR DE SINTAXIS en ${archivo}:\n${sintaxis.map((l) => `  ${l}`).join('\n')}\n`);
        }
        if (plurales.length) {
            conPlural.add(archivo);
            process.stdout.write(`\nPLURAL (trPlural) en ${archivo}: en una plantilla lo comprueba el pintado de abajo; en el script, una prueba:\n${plurales.map((l) => `  ${l}`).join('\n')}\n`);
        }
        if (!restos.length) {
            if (!sintaxis.length && !plurales.length) process.stdout.write(`solo envolturas: ${archivo}\n`);
            continue;
        }
        otros++;
        process.stdout.write(`\nOTROS CAMBIOS en ${archivo} (justificar):\n${restos.map((l) => `  ${l}`).join('\n')}\n`);
    }
    process.stdout.write('\nPlantillas pintadas en español, base contra hoy:\n');
    let distintas = 0;
    for (const { archivo, igual, igualSinMarcas, sinRamas, error } of await pintarIgual(process.argv[i + 1])) {
        let estado;
        if (igual) estado = 'IGUAL';
        else if (igualSinMarcas) estado = 'IGUAL salvo marcas de fragmento (nodos de texto vacíos)';
        else if (sinRamas && conPlural.has(archivo)) estado = 'IGUAL con una sola rama (el plural quitó condiciones; ver tests/js/i18nPlural.test.mjs)';
        else {
            estado = 'DISTINTA';
            distintas++;
        }
        process.stdout.write(`  ${estado}: ${archivo}${error ? ` (el arnés no la pinta completa: ${error})` : ''}\n`);
    }
    process.exit(otros || distintas ? 1 : 0);
}
