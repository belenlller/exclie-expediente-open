#!/usr/bin/env node
// Revisión de los diccionarios de la interfaz contra el código de hoy.
//
// Uso, desde la raíz del repositorio:   node tools/i18n/revisar.mjs
// Sale con 1 si hay errores. La prueba tests/js/i18nDiccionarios.test.mjs corre esta misma revisión.
//
// Errores (rompen la prueba):
//   - una llave que ya no existe en el código (salvo las de tools/i18n/llaves-sin-codigo.json, con su motivo);
//   - una traducción vacía;
//   - huecos {n} distintos entre la frase en español y su traducción;
//   - la misma llave con dos traducciones distintas en un idioma;
//   - un archivo de japonés sin la primera línea «// 日本語はAI翻訳で、継続的に改善しています。»;
//   - una llave en el diccionario de un área donde no se usa, o que también se muestra en otra área (va en «comun»);
//   - en japonés, una traducción con notación sin normalizar («...», paréntesis o «:» de medio ancho junto a texto
//     japonés, rangos con guion, espacios junto a 、。「」): la corrige `node tools/i18n/notacion-ja.mjs --escribir`.
// Y para los bloques de contexto ('@contexto': { frase: traducción }, tools/i18n/MECANISMO.md, «Palabras con dos
// sentidos»), las mismas reglas por pareja (contexto, frase):
//   - nombre de contexto inválido (minúsculas, números y guiones) o bloque que no es un objeto;
//   - una frase que en el código nunca se pide con ese contexto (v-contexto, trEn o trPlural con contexto);
//   - traducción vacía, huecos distintos, o dos traducciones de la misma pareja en un idioma;
//   - una pareja en el diccionario de un área que también se pide desde otra área (va en «comun»);
//   - un contexto que el código pide y ningún diccionario define (casi siempre, un nombre mal escrito).
// Avisos (no rompen): traducciones que todavía no se aplican en ningún lado y textos con traducción que en un área ya
// dentro del mecanismo siguen sin envolver con tr().
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { calcularEstado, relativa } from './estado.mjs';
import { normalizarNotacion } from './notacion-ja.mjs';
import { AREA_COMUN, NOMBRE_DE_CONTEXTO, huecos } from '../../resources/js/i18n/interfaz/compilar/reglas.js';

const AQUI = path.dirname(fileURLToPath(import.meta.url));
export const AVISO_JA = '// 日本語はAI翻訳で、継続的に改善しています。';

export async function revisar({ dir } = {}) {
    const estado = await calcularEstado({ dir });
    const { textos, porIdioma, archivos, porArea, traduccion } = estado;
    const sinCodigo = JSON.parse(fs.readFileSync(path.join(AQUI, 'llaves-sin-codigo.json'), 'utf8')).llaves;
    const usos = new Map();
    const usosEn = new Map(); // `${contexto}\u0000${frase}` → apariciones con ese contexto
    const contextosDelCodigo = new Map(); // contexto → apariciones
    for (const e of textos) {
        if (!usos.has(e.texto)) usos.set(e.texto, []);
        usos.get(e.texto).push(e);
        if (e.ctx) {
            const k = `${e.ctx}\u0000${e.texto}`;
            if (!usosEn.has(k)) usosEn.set(k, []);
            usosEn.get(k).push(e);
            if (!contextosDelCodigo.has(e.ctx)) contextosDelCodigo.set(e.ctx, []);
            contextosDelCodigo.get(e.ctx).push(e);
        }
    }
    const contextosDefinidos = new Set();
    const donde = (lista) => lista.slice(0, 3).map((e) => `${e.archivo.replace(/^resources\/js\//, '')}:${e.linea}`).join(', ')
        + (lista.length > 3 ? ` y ${lista.length - 3} más` : '');

    const errores = [];
    const avisos = [];
    const vistas = new Map();
    for (const a of archivos) {
        const rel = relativa(a.ruta);
        if (a.lang === 'ja' && !a.fuente.startsWith(AVISO_JA)) errores.push(`${rel}: la primera línea debe ser «${AVISO_JA}»`);
        for (const [llave, valor] of Object.entries(porIdioma[a.lang][a.area])) {
            if (valor && typeof valor === 'object') {
                revisarContexto(a, rel, llave, valor);
                continue;
            }
            const u = usos.get(llave) ?? [];
            if (typeof valor !== 'string' || !valor.trim()) errores.push(`${rel}: «${llave}» tiene la traducción vacía`);
            if (!u.length && !sinCodigo[llave]) {
                errores.push(`${rel}: «${llave}» ya no existe en el código (no está en el catálogo); bórrala o corrige la llave`);
            }
            if (typeof valor === 'string' && huecos(llave).join() !== huecos(valor).join()) {
                errores.push(`${rel}: «${llave}» lleva los huecos [${huecos(llave)}] y su traducción [${huecos(valor)}]`);
            }
            revisarNotacion(a, rel, `«${llave}»`, valor);
            const clave = `${a.lang}\u0000${llave}`;
            const previa = vistas.get(clave);
            if (previa && previa.valor !== valor) {
                errores.push(`«${llave}» tiene dos traducciones en «${a.lang}»: «${previa.valor}» (${previa.rel}) y «${valor}» (${rel})`);
            }
            vistas.set(clave, { valor, rel });
            if (a.area !== AREA_COMUN && u.length) {
                if (!u.some((e) => e.diccionario === a.area && !e.excluido)) {
                    errores.push(`${rel}: «${llave}» no se usa en el área «${a.area}» (se usa en ${donde(u)}); va en el diccionario de esa área o en ${AREA_COMUN}.js`);
                }
                const fuera = u.filter((e) => e.diccionario !== a.area && e.envuelto);
                if (fuera.length) {
                    errores.push(`${rel}: «${llave}» también se muestra fuera del área «${a.area}» (${donde(fuera)}); muévela a ${AREA_COMUN}.js para que esté cargada ahí`);
                }
            }
            if (u.length && !u.some((e) => e.envuelto)) {
                avisos.push(`«${llave}» (${a.lang}/${a.area}) todavía no se aplica en ningún lado: ${donde(u)}`);
            }
        }
    }
    for (const [contexto, apariciones] of contextosDelCodigo) {
        if (!NOMBRE_DE_CONTEXTO.test(contexto)) {
            errores.push(`«${contexto}» no es un nombre de contexto válido (minúsculas, números y guiones): ${donde(apariciones)}`);
        } else if (!contextosDefinidos.has(contexto)) {
            errores.push(`el contexto «${contexto}» se pide en ${donde(apariciones)} pero ningún diccionario tiene el bloque '@${contexto}' (¿nombre mal escrito?)`);
        }
    }
    for (const e of textos) {
        if (e.envuelto || e.excluido || e.dato || !porArea.has(e.diccionario)) continue;
        const idiomas = Object.keys(porIdioma).filter((l) => traduccion(l, e));
        if (idiomas.length) {
            avisos.push(`${e.archivo.replace(/^resources\/js\//, '')}:${e.linea} «${e.texto}» (tipo ${e.tipo}) tiene traducción (${idiomas.join(', ')}) pero no está envuelto: tr()`);
        }
    }
    return { errores, avisos: [...new Set(avisos)], estado };

    // Notación del japonés (tools/i18n/notacion-ja.mjs): lo que la pasada corrige no vuelve a entrar.
    function revisarNotacion(a, rel, nombre, valor) {
        if (a.lang !== 'ja' || typeof valor !== 'string') return;
        const normal = normalizarNotacion(valor);
        if (normal !== valor) {
            errores.push(`${rel}: ${nombre} tiene notación sin normalizar: «${valor}» → «${normal}» (node tools/i18n/notacion-ja.mjs --escribir)`);
        }
    }

    // Un bloque '@contexto' de un diccionario.
    function revisarContexto(a, rel, llave, bloque) {
        const contexto = llave.slice(1);
        if (!llave.startsWith('@') || !NOMBRE_DE_CONTEXTO.test(contexto) || Array.isArray(bloque)) {
            errores.push(`${rel}: «${llave}» no es un bloque de contexto válido; se escribe '@nombre': { 'Frase': 'traducción' } (minúsculas, números y guiones)`);
            return;
        }
        contextosDefinidos.add(contexto);
        for (const [frase, valor] of Object.entries(bloque)) {
            const u = usosEn.get(`${contexto}\u0000${frase}`) ?? [];
            const nombre = `«${frase}» del contexto «${contexto}»`;
            if (typeof valor !== 'string' || !valor.trim()) errores.push(`${rel}: ${nombre} tiene la traducción vacía`);
            if (!u.length && !sinCodigo[`@${contexto}:${frase}`]) {
                const general = usos.get(frase)?.length
                    ? `la frase existe, pero nunca se pide con v-contexto:${contexto} ni trEn('${contexto}') (${donde(usos.get(frase))})`
                    : 'la frase ya no existe en el código';
                errores.push(`${rel}: ${nombre}: ${general}`);
            }
            if (typeof valor === 'string' && huecos(frase).join() !== huecos(valor).join()) {
                errores.push(`${rel}: ${nombre} lleva los huecos [${huecos(frase)}] y su traducción [${huecos(valor)}]`);
            }
            revisarNotacion(a, rel, nombre, valor);
            const clave = `${a.lang}\u0000@${contexto}\u0000${frase}`;
            const previa = vistas.get(clave);
            if (previa && previa.valor !== valor) {
                errores.push(`${nombre} tiene dos traducciones en «${a.lang}»: «${previa.valor}» (${previa.rel}) y «${valor}» (${rel})`);
            }
            vistas.set(clave, { valor, rel });
            if (a.area !== AREA_COMUN && u.length) {
                if (!u.some((e) => e.diccionario === a.area && !e.excluido)) {
                    errores.push(`${rel}: ${nombre} no se pide en el área «${a.area}» (se pide en ${donde(u)}); va en el diccionario de esa área o en ${AREA_COMUN}.js`);
                }
                const fuera = u.filter((e) => e.diccionario !== a.area && e.envuelto);
                if (fuera.length) {
                    errores.push(`${rel}: ${nombre} también se pide fuera del área «${a.area}» (${donde(fuera)}); muévela al bloque '@${contexto}' de ${AREA_COMUN}.js`);
                }
            }
            if (u.length && !u.some((e) => e.envuelto)) {
                avisos.push(`${nombre} (${a.lang}/${a.area}) todavía no se aplica en ningún lado: ${donde(u)}`);
            }
        }
    }
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const { errores, avisos } = await revisar();
    for (const a of avisos) process.stdout.write(`aviso: ${a}\n`);
    for (const e of errores) process.stdout.write(`ERROR: ${e}\n`);
    process.stdout.write(`\n${errores.length} errores, ${avisos.length} avisos.\n`);
    process.exit(errores.length ? 1 : 0);
}
