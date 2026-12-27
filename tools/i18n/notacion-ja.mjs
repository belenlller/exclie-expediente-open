#!/usr/bin/env node
// Notación del japonés en los diccionarios de la interfaz.
//
// Uso, desde la raíz del repositorio:
//   node tools/i18n/notacion-ja.mjs              lista lo que cambiaría (no escribe)
//   node tools/i18n/notacion-ja.mjs --escribir   corrige los valores en resources/js/i18n/interfaz/diccionarios/ja/
//
// Solo toca la traducción (el valor), nunca la llave, y solo en frases que llevan kana o kanji. Reglas
// (puntuación de ancho completo, cifras de medio ancho y
// sin espacios entre caracteres japoneses):
//   1. Puntos suspensivos: «...» → «…».
//   2. Paréntesis ASCII alrededor de texto japonés, o pegados a un carácter japonés, → （）. La numeración «A1) texto»
//      → «A1）texto».
//   3. «:», «!» y «?» de medio ancho detrás de un carácter japonés → «：», «！», «？» (sin el espacio que seguía). No
//      toca horas («8:00») ni lo que va detrás de una letra latina («diagnóstico:» es lo que se dicta).
//   4. Rangos entre cifras o entre huecos con guion o raya corta → «〜» («0-10» → «0〜10», «{0}–{1}» → «{0}〜{1}»). No
//      toca teléfonos, fechas, códigos postales, siglas ni números de domicilio pegados al nombre del lugar
//      («090-1234-5678», «2024-03-15», «100-0001», «ICD-10», «千代田1-1»).
//   5. Espacios sobrantes dentro de la frase: después de 「（、。：, antes de 」）、。：, y antes de 「（ cuando les precede
//      un carácter japonés («、 3人» → «、3人», «患者 （任意）» → «患者（任意）»). El espacio entre dos kana o kanji se
//      respeta (apellido y nombre: «山田 花子»), y también el que separa una tabla («（cm） | 児頭下降») o una lista
//      («…する… 2. …»).
//   6. «4x4» entre cifras → «4×4»; « — » detrás de un carácter japonés → «：».
// Nunca toca los huecos {n}, las cifras, las unidades ni lo que no está junto a texto japonés. revisar.mjs da error si
// un valor de un diccionario de japonés no está ya normalizado, para que no vuelva a entrar.
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const AQUI = path.dirname(fileURLToPath(import.meta.url));
export const DIR_JA = path.resolve(AQUI, '../../resources/js/i18n/interfaz/diccionarios/ja');

// Kana, kanji y signos de ancho completo (incluye 「」（）、。・ー…).
const KANA_KANJI = '\\u3040-\\u30ff\\u3400-\\u9fff\\uf900-\\ufaff々〆';
const SIGNOS_JA = '\\u3000-\\u303f\\uff01-\\uff0f\\uff1a-\\uff20\\uff3b-\\uff40\\uff5b-\\uff65…';
const J = `[${KANA_KANJI}${SIGNOS_JA}]`;
const TIENE_JAPONES = new RegExp(`[${KANA_KANJI}]`);
const ES_J = new RegExp(`^${J}$`);

export function esJapones(texto) {
    return TIENE_JAPONES.test(texto);
}

function parentesis(t) {
    // Pares sin anidar: se cambian si adentro hay japonés o si por fuera tocan un carácter japonés.
    let antes;
    do {
        antes = t;
        t = t.replace(/\(([^()（）]*)\)/g, (m, dentro, i, s) => {
            const previo = s[i - 1] ?? '';
            const siguiente = s[i + m.length] ?? '';
            if (TIENE_JAPONES.test(dentro) || ES_J.test(previo) || ES_J.test(siguiente)) return `（${dentro}）`;
            return m;
        });
    } while (t !== antes);
    // Numeración de apartados: «A1) texto» → «A1）texto».
    return t.replace(new RegExp(`(^|[^\\w])([A-Z]\\d{1,2})\\) ?(?=${J})`, 'g'), '$1$2）');
}

export function normalizarNotacion(texto) {
    if (typeof texto !== 'string' || !esJapones(texto)) return texto;
    let t = texto;
    // 1. Puntos suspensivos.
    t = t.replace(/\.{3,}/g, '…');
    // 2. Paréntesis.
    t = parentesis(t);
    // 3. Signos detrás de un carácter japonés.
    t = t.replace(new RegExp(`(${J}):(?!\\d) ?`, 'g'), '$1：');
    t = t.replace(new RegExp(`(${J})! ?`, 'g'), '$1！');
    t = t.replace(new RegExp(`(${J})\\? ?`, 'g'), '$1？');
    // 4. Rangos: cifra–cifra (sin cadenas de guiones, sin ceros a la izquierda) y hueco–hueco.
    const NUM = '(?:0|[1-9]\\d*)(?:\\.\\d+)?';
    t = t.replace(new RegExp(`(?<![\\w.\\-–/:{${KANA_KANJI}])(${NUM}) ?[-–] ?(${NUM})(?![\\w.\\-–/:])`, 'g'), '$1〜$2');
    t = t.replace(/(\{\d+\}) ?[-–] ?(\{\d+\})(?! ?[-–])/g, '$1〜$2');
    // 6. Multiplicación entre cifras y raya larga detrás de japonés.
    t = t.replace(/(\d) ?x ?(\d)/g, '$1×$2');
    t = t.replace(new RegExp(`(${J}) — `, 'g'), '$1：');
    // 5. Espacios junto a un signo de ancho completo entre caracteres japoneses (al final: los pasos anteriores pueden
    //    dejar uno). Entre dos kana o kanji se respeta: es el espacio de «山田 花子» entre apellido y nombre.
    t = t.replace(/([「『（【〔、。：]) +(?=\S)/g, '$1');
    t = t.replace(/(\S) +(?=[」』）】〕、。：])/g, '$1');
    t = t.replace(new RegExp(`(${J}) +(?=[「『（【〔])`, 'g'), '$1');
    return t;
}

// ---------------------------------------------------------------------------------------------------------------
// Reescritura de los archivos: renglón por renglón, solo el literal del valor ('llave': 'valor',).

const RENGLON = /^(\s*)('(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*")(\s*:\s*)'((?:[^'\\]|\\.)*)'(,?\s*(?:\/\/.*)?)$/;

function leerLiteral(cuerpo) {
    return cuerpo.replace(/\\(.)/g, '$1');
}

function escribirLiteral(texto) {
    return texto.replace(/\\/g, '\\\\').replace(/'/g, "\\'");
}

export function normalizarFuente(fuente) {
    const cambios = [];
    const renglones = fuente.split('\n').map((r, i) => {
        const m = r.match(RENGLON);
        if (!m) return r;
        const valor = leerLiteral(m[4]);
        const nuevo = normalizarNotacion(valor);
        if (nuevo === valor) return r;
        cambios.push({ renglon: i + 1, antes: valor, despues: nuevo });
        return `${m[1]}${m[2]}${m[3]}'${escribirLiteral(nuevo)}'${m[5]}`;
    });
    return { fuente: renglones.join('\n'), cambios };
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const escribir = process.argv.includes('--escribir');
    let total = 0;
    for (const f of fs.readdirSync(DIR_JA).filter((x) => x.endsWith('.js')).sort()) {
        const ruta = path.join(DIR_JA, f);
        const { fuente, cambios } = normalizarFuente(fs.readFileSync(ruta, 'utf8'));
        for (const c of cambios) process.stdout.write(`${f}:${c.renglon}\n  - ${c.antes}\n  + ${c.despues}\n`);
        total += cambios.length;
        if (escribir && cambios.length) fs.writeFileSync(ruta, fuente);
    }
    process.stdout.write(`\n${total} valores ${escribir ? 'corregidos' : 'por corregir (usa --escribir)'}.\n`);
}
