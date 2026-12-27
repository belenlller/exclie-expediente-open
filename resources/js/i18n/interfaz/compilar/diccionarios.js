// Lectura de los diccionarios desde Node (al compilar y en las herramientas de tools/i18n). El navegador no usa este
// archivo: baja los diccionarios con cargadores.js.
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

export const DIR_DICCIONARIOS = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', 'diccionarios');

// { ja: { comun: { llave: traducción }, 'pages-patients': {…} }, en: {…} } y la lista de archivos leídos.
// `fresco` evita la caché de módulos de Node (para releer en `npm run dev` cuando cambia un diccionario).
export async function leerDiccionarios({ dir = DIR_DICCIONARIOS, fresco = false } = {}) {
    const porIdioma = {};
    const archivos = [];
    if (!fs.existsSync(dir)) return { porIdioma, archivos };
    const idiomas = fs.readdirSync(dir, { withFileTypes: true }).filter((e) => e.isDirectory()).map((e) => e.name).sort();
    for (const lang of idiomas) {
        const nombres = fs.readdirSync(path.join(dir, lang)).filter((n) => n.endsWith('.js')).sort();
        for (const nombre of nombres) {
            const ruta = path.join(dir, lang, nombre);
            const url = pathToFileURL(ruta).href + (fresco ? `?v=${fs.statSync(ruta).mtimeMs}` : '');
            const modulo = await import(url);
            const area = nombre.replace(/\.js$/, '');
            porIdioma[lang] ??= {};
            porIdioma[lang][area] = modulo.default ?? {};
            archivos.push({ lang, area, ruta, fuente: fs.readFileSync(ruta, 'utf8') });
        }
    }
    return { porIdioma, archivos };
}

// Conjunto de llaves con sus contextos: un Set con las llaves de traducción general y, en `contextos`, un
// Map(contexto → Set(llave)) con las de los bloques '@contexto' (resources/js/i18n/interfaz/index.js).
export function conjuntoDeLlaves() {
    const s = new Set();
    s.contextos = new Map();
    return s;
}

function agregarLlaves(destino, dic) {
    for (const [llave, valor] of Object.entries(dic)) {
        if (typeof valor === 'string') {
            if (valor) destino.add(llave);
        } else if (valor && typeof valor === 'object' && llave.startsWith('@')) {
            const contexto = llave.slice(1);
            if (!destino.contextos.has(contexto)) destino.contextos.set(contexto, new Set());
            for (const [frase, t] of Object.entries(valor)) if (typeof t === 'string' && t) destino.contextos.get(contexto).add(frase);
        }
    }
}

// Llaves con traducción en algún idioma, por archivo de área: Map(área → Set(llave), con `.contextos`).
export function llavesPorArea(porIdioma) {
    const mapa = new Map();
    for (const areas of Object.values(porIdioma)) {
        for (const [area, dic] of Object.entries(areas)) {
            if (!mapa.has(area)) mapa.set(area, conjuntoDeLlaves());
            agregarLlaves(mapa.get(area), dic);
        }
    }
    return mapa;
}

// Une conjuntos de llaves (generales y por contexto).
export function unirLlaves(...conjuntos) {
    const s = conjuntoDeLlaves();
    for (const c of conjuntos) {
        if (!c) continue;
        for (const llave of c) s.add(llave);
        for (const [contexto, llaves] of c.contextos ?? []) {
            if (!s.contextos.has(contexto)) s.contextos.set(contexto, new Set());
            for (const llave of llaves) s.contextos.get(contexto).add(llave);
        }
    }
    return s;
}

// Función para la transformación de plantillas. Un área entra al mecanismo cuando tiene su propio archivo de
// diccionario (en cualquier idioma): en sus archivos se envuelven las llaves de su área y las de «comun». Los archivos
// de un área sin diccionario propio se compilan como siempre (las frases de «comun» les llegan solo por tr()).
// Las llaves de contexto siguen la misma regla: las del área y las de «comun».
export function crearLlavesDe(porArea, { areaDeArchivo }) {
    const cache = new Map();
    const comun = porArea.get('comun') ?? conjuntoDeLlaves();
    const vacio = conjuntoDeLlaves();
    return (rel) => {
        const area = areaDeArchivo(rel);
        if (!cache.has(area)) {
            const propias = area === 'comun' ? null : porArea.get(area);
            cache.set(area, propias ? unirLlaves(comun, propias) : vacio);
        }
        return cache.get(area);
    };
}

// Áreas (nombre de archivo) que tienen diccionario en algún idioma.
export function areasConDiccionario(porIdioma) {
    const areas = new Set();
    for (const porArea of Object.values(porIdioma)) for (const area of Object.keys(porArea)) areas.add(area);
    return areas;
}
