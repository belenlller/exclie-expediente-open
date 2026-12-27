#!/usr/bin/env node
// Qué frases del catálogo no tienen traducción, por idioma y por área.
//
// Uso, desde la raíz del repositorio:
//   node tools/i18n/pendientes.mjs                           tabla de todas las áreas en ja, en y fr
//   node tools/i18n/pendientes.mjs --idioma ja               solo japonés
//   node tools/i18n/pendientes.mjs --idioma ja --area "Pages/Patients"            lista de lo que falta en esa área
//   node tools/i18n/pendientes.mjs --idioma ja --area "Pages/Patients" --plantilla
//        renglones listos para pegar en el diccionario (llave, traducción vacía y dónde se usa)
//   node tools/i18n/pendientes.mjs --archivo resources/js/Pages/V2/Patients/Create.vue --idioma ja   por archivo
//   --grupo medico|admin|paciente   filtra por quién ve el texto;  --json   salida para otra herramienta
//   --con-siglas   cuenta también siglas y ejemplos (A+, CURP, PEGJ900115ABC), que normalmente no se traducen
//   --help         esta ayuda
//
// Columnas: «únicos» = frases distintas del área (sin los archivos excluidos); «traducidas» = con traducción en el
// diccionario del área o en «comun»; «sin envolver» = traducidas que en pantalla siguen en español porque nadie las pasa
// por la traducción (falta tr() en el script o en una expresión, o el área todavía no tiene diccionario propio).
// Una frase con contexto (v-contexto, trEn) cuenta aparte, como «frase [contexto]»: la plantilla la pone en el bloque
// '@contexto' de su diccionario. Si una frase que falta ya está traducida en el diccionario de otra área, la plantilla
// lo dice y la propone en comun.js con esa traducción (una frase de dos áreas vive en comun.js).
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { calcularEstado } from './estado.mjs';
import { AREA_COMUN } from '../../resources/js/i18n/interfaz/compilar/reglas.js';

// Las líneas de comentario del principio de este archivo, sin «// ».
function ayuda() {
    const yo = fs.readFileSync(fileURLToPath(import.meta.url), 'utf8').split('\n');
    return yo.slice(1).filter((l, i, a) => a.slice(0, i + 1).every((x) => x.startsWith('//'))).map((l) => l.replace(/^\/\/ ?/, '')).join('\n');
}

export function opciones(argv) {
    const o = { idiomas: null, area: null, archivo: null, grupo: null, plantilla: false, json: false, conSiglas: false, ayuda: false };
    const valor = (i, nombre) => {
        if (i >= argv.length || argv[i].startsWith('--')) throw new Error(`a ${nombre} le falta el valor (node tools/i18n/pendientes.mjs --help)`);
        return argv[i];
    };
    for (let i = 0; i < argv.length; i++) {
        const a = argv[i];
        if (a === '--idioma') o.idiomas = valor(++i, a).split(',');
        else if (a === '--area') o.area = valor(++i, a);
        else if (a === '--archivo') o.archivo = valor(++i, a);
        else if (a === '--grupo') o.grupo = valor(++i, a);
        else if (a === '--plantilla') o.plantilla = true;
        else if (a === '--json') o.json = true;
        else if (a === '--con-siglas') o.conSiglas = true;
        else if (a === '--help' || a === '-h') o.ayuda = true;
        else throw new Error(`opción desconocida: ${a} (node tools/i18n/pendientes.mjs --help)`);
    }
    return o;
}

const corto = (f) => f.replace(/^resources\/js\//, '');
const comillas = (s) => `'${s.replace(/\\/g, '\\\\').replace(/'/g, "\\'")}'`;
// Una frase y su contexto: la unidad que se traduce.
const unidad = (e) => (e.ctx ? `${e.texto}\u0000${e.ctx}` : e.texto);

export async function pendientes(o) {
    const { textos, porArea, porIdioma, traduccion, idiomas: disponibles } = await calcularEstado();
    const idiomas = o.idiomas ?? ['ja', 'en', 'fr'].filter((l) => disponibles.includes(l) || l === 'ja');
    // Fuera: archivos excluidos, valores que son datos ({ value }) y siglas (A+, CURP, ejemplos como PEGJ900115ABC),
    // salvo con --con-siglas.
    let lista = textos.filter((e) => !e.excluido && !e.dato && (o.conSiglas || e.idioma !== 'sigla'));
    if (o.grupo) lista = lista.filter((e) => e.grupo === o.grupo);
    if (o.area) lista = lista.filter((e) => e.area === o.area || e.diccionario === o.area);
    if (o.archivo) lista = lista.filter((e) => e.archivo === o.archivo || e.archivo === `resources/js/${o.archivo}`);
    const areasDeLlave = new Map();
    for (const e of textos) {
        const k = unidad(e);
        if (!areasDeLlave.has(k)) areasDeLlave.set(k, new Set());
        areasDeLlave.get(k).add(e.diccionario);
    }
    // Dónde está ya traducida cada frase, por idioma: «idioma\u0000unidad» → [{ area, valor }].
    const yaTraducida = new Map();
    for (const [lang, areas] of Object.entries(porIdioma)) {
        for (const [area, dic] of Object.entries(areas)) {
            for (const [llave, valor] of Object.entries(dic)) {
                const pares = typeof valor === 'string' ? [[llave, valor]]
                    : (valor && typeof valor === 'object' && llave.startsWith('@')
                        ? Object.entries(valor).map(([f, t]) => [`${f}\u0000${llave.slice(1)}`, t]) : []);
                for (const [k, t] of pares) {
                    if (typeof t !== 'string' || !t) continue;
                    const clave = `${lang}\u0000${k}`;
                    if (!yaTraducida.has(clave)) yaTraducida.set(clave, []);
                    yaTraducida.get(clave).push({ area, valor: t });
                }
            }
        }
    }

    const porAreaFilas = new Map();
    for (const e of lista) {
        if (!porAreaFilas.has(e.area)) porAreaFilas.set(e.area, []);
        porAreaFilas.get(e.area).push(e);
    }
    const tabla = [];
    for (const [area, filas] of porAreaFilas) {
        const unicos = new Map();
        for (const e of filas) if (!unicos.has(unidad(e))) unicos.set(unidad(e), filas.filter((x) => unidad(x) === unidad(e)));
        for (const lang of idiomas) {
            let traducidas = 0;
            let sinEnvolver = 0;
            const faltan = [];
            for (const [clave, usos] of unicos) {
                if (usos.some((u) => traduccion(lang, u))) {
                    traducidas++;
                    if (usos.some((u) => !u.envuelto)) sinEnvolver++;
                } else {
                    faltan.push({ texto: usos[0].texto, ctx: usos[0].ctx, clave, usos, en: yaTraducida.get(`${lang}\u0000${clave}`) ?? [] });
                }
            }
            tabla.push({
                area, diccionario: filas[0].diccionario, conDiccionario: porArea.has(filas[0].diccionario), idioma: lang,
                textos: filas.length, unicos: unicos.size, traducidas, sinEnvolver, faltan,
            });
        }
    }
    tabla.sort((a, b) => b.textos - a.textos || (a.area < b.area ? -1 : 1) || (a.idioma < b.idioma ? -1 : 1));
    return { tabla, areasDeLlave };
}

// Renglones del diccionario de un destino: las frases generales y, aparte, un bloque por contexto.
function renglones(lista, f) {
    const linea = (x, sangria) => {
        const u = x.usos[0];
        const nota = `${corto(u.archivo)}:${u.linea} ${u.tipo}${u.automatico ? '' : ', falta tr()'}${(u.marcas ?? []).length ? ` [${u.marcas.join(',')}]` : ''}`;
        const otra = x.en.filter((y) => y.area !== f.diccionario && y.area !== AREA_COMUN);
        const previa = otra[0]?.valor ?? '';
        const aviso = otra.length ? ` · ya está en ${otra.map((y) => `${y.area}.js`).join(', ')}: bórrala de ahí` : '';
        return `${sangria}${comillas(x.texto)}: ${comillas(previa)}, // ${nota}${aviso}\n`;
    };
    let out = '';
    for (const x of lista.filter((y) => !y.ctx)) out += linea(x, '    ');
    const contextos = [...new Set(lista.filter((y) => y.ctx).map((y) => y.ctx))].sort();
    for (const c of contextos) {
        out += `    '@${c}': {\n`;
        for (const x of lista.filter((y) => y.ctx === c)) out += linea(x, '        ');
        out += '    },\n';
    }
    return out;
}

function imprimir(o, { tabla, areasDeLlave }) {
    const detalle = Boolean(o.area || o.archivo);
    if (!detalle) {
        process.stdout.write('| Área | Diccionario | ¿Entró? | Idioma | Textos | Únicos | Traducidas | Faltan | Sin envolver |\n');
        process.stdout.write('|---|---|---|---|---:|---:|---:|---:|---:|\n');
        for (const f of tabla) {
            const pct = f.unicos ? ` (${((100 * f.traducidas) / f.unicos).toFixed(0)} %)` : '';
            process.stdout.write(`| ${f.area} | ${f.diccionario}.js | ${f.conDiccionario ? 'sí' : 'no'} | ${f.idioma} | ${f.textos} | ${f.unicos} | ${f.traducidas}${pct} | ${f.faltan.length} | ${f.sinEnvolver} |\n`);
        }
        const tot = {};
        for (const f of tabla) {
            tot[f.idioma] ??= { unicos: 0, traducidas: 0 };
            tot[f.idioma].unicos += f.unicos;
            tot[f.idioma].traducidas += f.traducidas;
        }
        process.stdout.write(`\nSuma por idioma (únicos contados por área): ${Object.entries(tot).map(([l, t]) => `${l} ${t.traducidas} de ${t.unicos}`).join(' · ')}\n`);
        return;
    }
    for (const f of tabla) {
        process.stdout.write(`\n## ${f.area} · ${f.idioma}: ${f.traducidas} de ${f.unicos} traducidas, faltan ${f.faltan.length}${f.conDiccionario ? '' : ` (el área todavía no tiene ${f.idioma}/${f.diccionario}.js: crear el archivo la hace entrar)`}\n`);
        if (o.plantilla) {
            // A comun.js si la frase se usa en dos o más áreas, o si ya está traducida en el diccionario de otra área.
            const destino = (x) => ((areasDeLlave.get(x.clave)?.size ?? 0) > 1
                || x.en.some((y) => y.area !== f.diccionario && y.area !== AREA_COMUN) ? AREA_COMUN : f.diccionario);
            for (const d of [f.diccionario, AREA_COMUN]) {
                const suyas = f.faltan.filter((x) => destino(x) === d);
                if (!suyas.length) continue;
                process.stdout.write(`\n// → resources/js/i18n/interfaz/diccionarios/${f.idioma}/${d}.js\n`);
                process.stdout.write(renglones(suyas, f));
            }
        } else {
            for (const { texto, ctx, usos, en } of f.faltan) {
                const u = usos[0];
                const otra = en.filter((y) => y.area !== AREA_COMUN).map((y) => `${y.area}.js`);
                process.stdout.write(`- «${texto}»${ctx ? ` [${ctx}]` : ''} · ${usos.length} vez/veces · ${corto(u.archivo)}:${u.linea} tipo ${u.tipo}${u.automatico ? '' : ' (falta envolver con tr())'}${otra.length ? ` · ya traducida en ${otra.join(', ')} (va en comun.js)` : ''}\n`);
            }
        }
    }
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    let o;
    try {
        o = opciones(process.argv.slice(2));
    } catch (e) {
        process.stderr.write(`${e.message}\n`);
        process.exit(2);
    }
    if (o.ayuda) {
        process.stdout.write(`${ayuda()}\n`);
        process.exit(0);
    }
    const r = await pendientes(o);
    if (o.json) {
        process.stdout.write(`${JSON.stringify(r.tabla.map((f) => ({ ...f, faltan: f.faltan.map((x) => (x.ctx ? `${x.texto} [${x.ctx}]` : x.texto)) })), null, 2)}\n`);
    } else {
        imprimir(o, r);
    }
}
