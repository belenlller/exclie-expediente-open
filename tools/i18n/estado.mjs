// Estado del idioma de la interfaz: catálogo del código de hoy + diccionarios + qué textos quedan de verdad traducidos.
// Lo usan tools/i18n/pendientes.mjs, tools/i18n/revisar.mjs y las pruebas de tests/js/i18n*.test.mjs.
//
// Un texto del catálogo está «envuelto» (pasa por la traducción) si:
//   - lo envuelve la transformación de plantillas al compilar (tipos a, b y parte del c), lo que solo pasa en archivos
//     de un área con diccionario propio; se comprueba compilando de verdad cada plantilla; o
//   - el código ya lo pasa por tr(), tr`…`, trEn(), trPlural() o <TrFrase> (marca `envuelto_tr` del catálogo).
// Se decide por aparición, no por archivo: la transformación avisa de cada texto que envuelve con su tipo y su renglón
// (los mismos que registra el catálogo), así que una frase que está en la plantilla y en el script del mismo archivo
// cuenta como envuelta solo donde de verdad lo está.
// Y está «traducido» para un idioma si su llave está en el diccionario del área del archivo o en «comun» (con su
// contexto, si lo tiene: primero el bloque '@contexto' y luego la traducción general, como index.js).
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { parse, compileTemplate } from 'vue/compiler-sfc';
import { extraerTextos, traduccionVista } from './extraer.mjs';
import { leerDiccionarios, llavesPorArea, crearLlavesDe, conjuntoDeLlaves } from '../../resources/js/i18n/interfaz/compilar/diccionarios.js';
import { crearTransformador } from '../../resources/js/i18n/interfaz/compilar/plantilla.js';
import { areaDe, archivoDeArea, EXCLUIDOS } from '../../resources/js/i18n/interfaz/compilar/reglas.js';

export const RAIZ = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
export const relativa = (abs) => path.relative(RAIZ, abs.split('?')[0]).split(path.sep).join('/');
export const areaDeArchivo = (rel) => archivoDeArea(areaDe(rel));

// Identificador de una aparición: tipo, renglón y llave (lo que comparten el catálogo y la transformación).
export const aparicion = (tipo, linea, llave) => `${tipo}|${linea}|${llave}`;

// Textos que la transformación envuelve en cada plantilla: Map(archivo → Set(aparicion(tipo, renglón, llave))).
export function envueltasAlCompilar(archivos, llavesDe) {
    const mapa = new Map();
    for (const rel of archivos) {
        if (!rel.endsWith('.vue')) continue;
        const abs = path.join(RAIZ, rel);
        const { descriptor } = parse(fs.readFileSync(abs, 'utf8'), { filename: abs });
        if (!descriptor.template || descriptor.template.src) continue;
        const llaves = new Set();
        const lang = descriptor.scriptSetup?.lang || descriptor.script?.lang;
        compileTemplate({
            source: descriptor.template.content,
            ast: descriptor.template.ast,
            filename: abs,
            id: 'estado',
            transformAssetUrls: false,
            compilerOptions: {
                expressionPlugins: lang === 'ts' ? ['typescript'] : [],
                nodeTransforms: [crearTransformador({ llavesDe, relativa, alAplicar: (l, tipo, _a, extra) => llaves.add(aparicion(tipo, extra?.linea, l)) })],
            },
        });
        if (llaves.size) mapa.set(rel, llaves);
    }
    return mapa;
}

// `dir`: otra carpeta de diccionarios (las pruebas la usan con diccionarios defectuosos a propósito).
export async function calcularEstado({ dir } = {}) {
    const { finales } = await extraerTextos();
    const { porIdioma, archivos } = await leerDiccionarios(dir ? { dir, fresco: true } : {});
    const porArea = llavesPorArea(porIdioma);
    const llavesDe = crearLlavesDe(porArea, { areaDeArchivo });
    const archivosConTexto = [...new Set(finales.map((e) => e.archivo))];
    const compiladas = envueltasAlCompilar(archivosConTexto, llavesDe);
    // Lo que la transformación envolvería sola si todas las frases tuvieran traducción (para saber si falta tr()).
    const todas = conjuntoDeLlaves();
    for (const e of finales) todas.add(e.texto);
    const posibles = envueltasAlCompilar(archivosConTexto, () => todas);
    const textos = finales.map((e) => {
        const yaEnvuelto = (e.marcas ?? []).includes('envuelto_tr');
        const id = aparicion(e.tipo, e.linea, e.texto);
        return {
            ...e,
            diccionario: archivoDeArea(e.area),
            excluido: EXCLUIDOS.has(e.archivo),
            // El valor que se guarda en una lista de opciones ({ label, value }) es un dato: nunca se traduce.
            dato: e.contexto === 'value' || /\[(value|model-value)\]$/.test(e.contexto),
            envuelto: yaEnvuelto || Boolean(compiladas.get(e.archivo)?.has(id)),
            // ¿Basta con traducirlo (y que su área tenga diccionario), o hay que envolverlo con tr() en el código?
            automatico: yaEnvuelto || Boolean(posibles.get(e.archivo)?.has(id)),
        };
    });
    const idiomas = Object.keys(porIdioma).sort();
    // Traducción que verá el usuario en el archivo de `e` (sin importar si el texto está envuelto).
    const traduccion = (lang, e) => traduccionVista(porIdioma, lang, e.texto, e.archivo, e.ctx);
    return { textos, porIdioma, archivos, porArea, idiomas, traduccion, compiladas };
}
