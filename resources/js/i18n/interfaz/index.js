// Idioma de las pantallas del médico y de administración.
//
// El texto fuente es el español escrito en los .vue y .js; la llave de cada traducción es esa misma frase, con los
// espacios colapsados y los huecos como {0}, {1}… (la misma llave que registra tools/i18n/catalogo.json).
//
// Para un usuario en español nada pasa por aquí más que una comparación y la lectura de `version` (para repintar si el
// idioma cambia sin recargar): no se descarga ningún diccionario y cada función devuelve exactamente el texto que recibió. Para otro idioma se descargan, por área, los diccionarios de
// ./diccionarios/<idioma>/<área>.js de las pantallas que se abren; lo que no tiene traducción se queda en español.
//
// Quién llama a qué (detalle en tools/i18n/MECANISMO.md):
//   - __exT, __exTEn y __exArea: solo el código que genera el compilador (compilar/plantilla.js y compilar/vite.js).
//   - tr, trEn y trPlural: el código de los componentes y de los .js (y la plantilla, por useLocale).
//   - fijarIdioma, conTextos, registrarCargadores: app-v2.js.
//
// Contexto (palabras con dos sentidos): una frase puede tener, además de su traducción general, traducciones con nombre
// de contexto («Recetas» general = 処方箋; en el contexto «dietas» = レシピ). En el diccionario van en un bloque
// `'@dietas': { 'Recetas': 'レシピ' }`; en la plantilla se piden con `v-contexto:dietas` (vale para el elemento y todo
// lo que tiene adentro) y en el script con trEn('dietas')('Recetas') o trEn('dietas')`${n} años`. Sin traducción en ese
// contexto se usa la general, y sin general queda el español. En español el contexto no cambia nada.
import { shallowRef, toDisplayString } from 'vue';

const IDIOMAS = ['es', 'en', 'ja', 'fr', 'ko'];
const COMUN = 'comun';
const ESPERA_MAXIMA_MS = 4000;

let idioma = 'es';
// Sube cada vez que llega un diccionario: lo que ya se pintó en otro idioma se vuelve a pintar con lo nuevo.
const version = shallowRef(0);
// idioma → Map(llave → traducción): la traducción general de cada frase.
const textos = new Map();
// idioma → Map(contexto → Map(llave → traducción)): los bloques '@contexto' de los diccionarios.
const textosEn = new Map();
// Nombre válido de un contexto (el mismo que exige tools/i18n/revisar.mjs).
export const NOMBRE_DE_CONTEXTO = /^[a-z][a-z0-9-]*$/;
// Áreas de los módulos que ya se cargaron en esta pestaña («comun» siempre).
const areas = new Set([COMUN]);
// `${idioma}/${área}` → promesa de carga (o null si esa área no tiene diccionario en ese idioma)
const cargas = new Map();
const pendientes = new Set();
let cargadores = {};
const llaves = new Map();

function idiomaValido(valor) {
    const l = String(valor || 'es').toLowerCase();
    return IDIOMAS.includes(l) ? l : 'es';
}

export function idiomaActual() {
    return idioma;
}

// Mapa que arma import.meta.glob('./diccionarios/*/*.js') (cargadores.js). En pruebas de Node no se registra nada.
export function registrarCargadores(mapa) {
    cargadores = mapa || {};
    if (idioma !== 'es') areas.forEach((a) => cargar(idioma, a));
}

// Lo inyecta el compilador al principio de cada módulo cuya área tiene diccionario.
export function __exArea(area) {
    if (areas.has(area)) return;
    areas.add(area);
    if (idioma !== 'es') cargar(idioma, area);
}

// Fija el idioma de la pestaña. En español devuelve null sin hacer nada más (quien llama sigue de inmediato); en otro
// idioma empieza a bajar los diccionarios de las áreas ya cargadas y devuelve la promesa que espera por ellos.
export function fijarIdioma(valor) {
    const nuevo = idiomaValido(valor);
    const cambio = nuevo !== idioma;
    idioma = nuevo;
    if (cambio) version.value++;
    if (idioma === 'es') return null;
    areas.forEach((a) => cargar(idioma, a));
    return esperarTextos();
}

// Espera a que terminen las descargas en curso, sin pasar de ESPERA_MAXIMA_MS: si un diccionario no llega, la
// pantalla sale en español en vez de quedarse en blanco.
export function esperarTextos(ms = ESPERA_MAXIMA_MS) {
    if (pendientes.size === 0) return Promise.resolve();
    return new Promise((resolver) => {
        const reloj = setTimeout(resolver, ms);
        Promise.allSettled([...pendientes]).then(() => {
            clearTimeout(reloj);
            resolver();
        });
    });
}

// Baja los diccionarios de otro idioma para las áreas ya cargadas sin cambiar el idioma de la pestaña. Es para una
// pantalla que se pinta en un idioma propio, distinto del de la interfaz: la de gracias del cuestionario público va en
// el idioma del cuestionario, y quien la abre (el paciente, sin sesión) tiene la interfaz en español. Lo que llega sube
// `version`, así que lo que ya se pintó con trIdioma(…, ese idioma) se vuelve a pintar traducido. En español (o con un
// idioma que la plataforma no tiene) devuelve null sin hacer nada.
export function cargarIdioma(valor) {
    const lang = idiomaValido(valor);
    if (lang === 'es') return null;
    areas.forEach((a) => cargar(lang, a));
    return esperarTextos();
}

// Para el `resolve` de Inertia: en español devuelve la misma promesa que recibió; en otro idioma, la misma página
// pero después de bajar los diccionarios de las áreas que esa página acaba de importar.
export function conTextos(promesa) {
    if (idioma === 'es') return promesa;
    return Promise.resolve(promesa).then((modulo) => esperarTextos().then(() => modulo));
}

function cargar(lang, area) {
    const clave = `${lang}/${area}`;
    if (cargas.has(clave)) return cargas.get(clave);
    const cargador = cargadores[`./diccionarios/${lang}/${area}.js`];
    if (!cargador) {
        cargas.set(clave, null);
        return null;
    }
    const promesa = Promise.resolve()
        .then(cargador)
        .then((modulo) => agregarDiccionario(lang, modulo?.default))
        .catch(() => {
            // Sin red o archivo roto: se queda en español. Se permite reintentar en la siguiente pantalla.
            cargas.delete(clave);
        })
        .finally(() => pendientes.delete(promesa));
    pendientes.add(promesa);
    cargas.set(clave, promesa);
    return promesa;
}

function mapaDe(padre, llave) {
    let mapa = padre.get(llave);
    if (!mapa) {
        mapa = new Map();
        padre.set(llave, mapa);
    }
    return mapa;
}

// Un diccionario: { 'Frase': 'traducción', …, '@contexto': { 'Frase': 'traducción en ese contexto' } }.
export function agregarDiccionario(lang, diccionario) {
    if (!diccionario || typeof diccionario !== 'object') return;
    const mapa = mapaDe(textos, lang);
    for (const [llave, valor] of Object.entries(diccionario)) {
        if (typeof valor === 'string') {
            if (valor.length > 0) mapa.set(llave, valor);
        } else if (valor && typeof valor === 'object' && llave.startsWith('@')) {
            const contexto = llave.slice(1);
            if (!NOMBRE_DE_CONTEXTO.test(contexto)) continue;
            const propio = mapaDe(mapaDe(textosEn, lang), contexto);
            for (const [frase, traduccion] of Object.entries(valor)) {
                if (typeof traduccion === 'string' && traduccion.length > 0) propio.set(frase, traduccion);
            }
        }
    }
    version.value++;
}

// Solo para pruebas: deja el módulo como recién cargado.
export function __reiniciar() {
    idioma = 'es';
    textos.clear();
    textosEn.clear();
    areas.clear();
    areas.add(COMUN);
    cargas.clear();
    pendientes.clear();
    cargadores = {};
    llaves.clear();
    version.value = 0;
}

function llaveDe(texto) {
    let llave = llaves.get(texto);
    if (llave === undefined) {
        llave = texto.replace(/\s+/g, ' ').trim();
        if (llaves.size > 5000) llaves.clear();
        llaves.set(texto, llave);
    }
    return llave;
}

function buscar(lang, texto, contexto) {
    // Leer `version` hace que la plantilla o el computed que pidió el texto se vuelva a calcular cuando llegue un
    // diccionario. Solo se lee fuera del español.
    if (version.value < 0) return undefined;
    const llave = llaveDe(texto);
    if (contexto) {
        const propia = textosEn.get(lang)?.get(contexto)?.get(llave);
        if (propia !== undefined) return propia;
    }
    return textos.get(lang)?.get(llave);
}

// La traducción conserva los espacios de los extremos del texto original (separan el texto de un icono o de otra
// etiqueta en la plantilla). Excepción para los idiomas que no separan palabras con espacios (japonés): junto a la
// puntuación de ancho completo no va espacio (REGLAS_JAPONES_ESCRITO.md: «sin espacios entre caracteres japoneses»),
// así que el espacio del extremo se quita si la traducción empieza o termina, de ese lado, con （「、。）」：・… («、 3人» →
// «、3人», « （エラー500）» → «（エラー500）»). Tampoco va espacio antes de un contador que se pega al número que lo
// precede: una traducción que empieza con 件 (no 件名 ni 件数, que son etiquetas), con 歳 o con 人の
// («<strong>3</strong> 件の診察» → «3件の診察», «35 歳» → «35歳»). Los espacios de
// adentro de la traducción son del traductor y no se tocan.
const SIN_ESPACIOS = new Set(['ja']);
const PUNTUACION_ANCHA = /[、。，．・：；！？（）「」『』【】〔〕［］｛｝〈〉《》…‥〜]/;
const PUNTUACION_AL_INICIO = new RegExp(`^${PUNTUACION_ANCHA.source}`);
const PUNTUACION_AL_FINAL = new RegExp(`${PUNTUACION_ANCHA.source}$`);
const CONTADOR_AL_INICIO = /^(件(?![名数])|歳|人の)/;

function conEspacios(original, traduccion, lang) {
    let inicio = /^\s*/.exec(original)[0];
    let fin = /\s*$/.exec(original)[0];
    if (SIN_ESPACIOS.has(lang)) {
        if (PUNTUACION_AL_INICIO.test(traduccion) || CONTADOR_AL_INICIO.test(traduccion)) inicio = '';
        if (PUNTUACION_AL_FINAL.test(traduccion)) fin = '';
    }
    return inicio + traduccion + fin;
}

function rellenar(plantilla, valores, aTexto) {
    return plantilla.replace(/\{(\d+)\}/g, (_, i) => (Number(i) < valores.length ? aTexto(valores[Number(i)]) : ''));
}

function unir(partes, valores, aTexto) {
    let s = partes[0] ?? '';
    for (let i = 0; i < valores.length; i++) s += aTexto(valores[i]) + (partes[i + 1] ?? '');
    return s;
}

function llaveDePartes(partes, n) {
    let s = partes[0] ?? '';
    for (let i = 0; i < n; i++) s += `{${i}}${partes[i + 1] ?? ''}`;
    return s;
}

// Lo que se pinta en español también queda suscrito a `version` (solo se lee; el texto no cambia). Sin esto, una
// plantilla o un computed calculados en español no se volvían a pintar cuando el idioma cambiaba en la misma pestaña
// (inicio de sesión, cambio de cuenta o de idioma sin recargar): quedaban en español hasta recargar.
// Para quien se queda en español `version` nunca cambia, así que no hay repintados.
function seguirIdioma() {
    return version.value;
}

function textoSimple(lang, texto, contexto) {
    if (lang === 'es') seguirIdioma();
    if (lang === 'es' || typeof texto !== 'string' || texto.length === 0) return texto;
    const t = buscar(lang, texto, contexto);
    return t === undefined ? texto : conEspacios(texto, t, lang);
}

// Corrida con huecos: partes de texto y valores intercalados. `aTexto` es toDisplayString para la plantilla y String
// para una plantilla de JavaScript, igual que haría el código original en español.
function corrida(lang, partes, valores, aTexto, contexto) {
    if (lang === 'es') {
        seguirIdioma();
        return unir(partes, valores, aTexto);
    }
    const original = llaveDePartes(partes, valores.length);
    const t = buscar(lang, original, contexto);
    if (t === undefined) return unir(partes, valores, aTexto);
    return conEspacios(original, rellenar(t, valores, aTexto), lang);
}

function traducir(lang, a, resto, contexto) {
    if (Array.isArray(a) && Array.isArray(a.raw)) return corrida(lang, a, resto, String, contexto); // tr`… ${x} …`
    if (Array.isArray(resto[0]) && typeof a === 'string') {
        // tr('Paciente {0} de {1}', [i, n])
        const valores = resto[0];
        if (lang === 'es') seguirIdioma();
        const base = lang === 'es' ? a : (buscar(lang, a, contexto) ?? a);
        return rellenar(base, valores, String);
    }
    return textoSimple(lang, a, contexto);
}

function exT(contexto, a, resto) {
    if (Array.isArray(a)) {
        if (Array.isArray(a.raw)) return corrida(idioma, a, resto, String, contexto);
        return corrida(idioma, a, resto[0] || [], toDisplayString, contexto);
    }
    return textoSimple(idioma, a, contexto);
}

// Una función por contexto, la misma cada vez (el código generado la llama en cada pintado).
function porContexto(cache, crear) {
    return (contexto) => {
        const nombre = typeof contexto === 'string' && NOMBRE_DE_CONTEXTO.test(contexto) ? contexto : '';
        let f = cache.get(nombre);
        if (!f) {
            f = crear(nombre || undefined);
            cache.set(nombre, f);
        }
        return f;
    };
}

// Para el código generado al compilar la plantilla:
//   __exT(' Guardar ')                 texto o atributo estático
//   __exT(['Paciente ', ' de ', ''], [i, n])   texto con {{ }} (toDisplayString, como la plantilla)
//   __exT`${n} años`                   plantilla de JavaScript dentro de una expresión (String, como JavaScript)
//   __exTEn('dietas')(…)               lo mismo, dentro de un elemento con v-contexto:dietas
export function __exT(a, ...resto) {
    return exT(undefined, a, resto);
}
export const __exTEn = porContexto(new Map(), (contexto) => (a, ...resto) => exT(contexto, a, resto));

// Para el <script>: tr('Guardar'), tr`${n} resultados`, tr('Paciente {0} de {1}', [i, n]).
export function tr(a, ...resto) {
    return traducir(idioma, a, resto);
}

// Lo mismo con contexto: trEn('dietas')('Recetas'), trEn('duracion')`${n} años`. En español, idéntico a tr.
export const trEn = porContexto(new Map(), (contexto) => (a, ...resto) => traducir(idioma, a, resto, contexto));

// Plural por frase completa (tools/i18n/MECANISMO.md, «Plurales»):
//   trPlural(n, '{0} archivo', '{0} archivos')
// es `n === 1 ? uno : varios` con {0} = n, y cada forma es su propia llave. Opciones:
//   valores: [b, c]   llenan {1}, {2}…   ·   esUno: la condición del original cuando no es `n === 1`
//   (`n > 1 ? 's' : ''` → { esUno: !(n > 1) })   ·   contexto: como trEn.
// Los huecos se pintan como en una plantilla de Vue (toDisplayString), que para un número es lo mismo que String().
// En español devuelve exactamente la forma elegida con sus huecos llenos.
function plural(lang, n, uno, varios, { valores = [], esUno = n === 1, contexto } = {}) {
    const forma = esUno ? uno : varios;
    if (typeof forma !== 'string') return forma;
    const todos = [n, ...valores];
    if (lang === 'es') {
        seguirIdioma();
        return rellenar(forma, todos, toDisplayString);
    }
    const nombre = typeof contexto === 'string' && NOMBRE_DE_CONTEXTO.test(contexto) ? contexto : undefined;
    const t = buscar(lang, forma, nombre);
    if (t === undefined) return rellenar(forma, todos, toDisplayString);
    return conEspacios(forma, rellenar(t, todos, toDisplayString), lang);
}

export function trPlural(n, uno, varios, opciones) {
    return plural(idioma, n, uno, varios, opciones);
}

// Con un idioma explícito (lo usa trPlural de composables/useLocale.js).
export function trPluralIdioma(lang, n, uno, varios, opciones) {
    return plural(idiomaValido(lang), n, uno, varios, opciones);
}

// Con un idioma explícito (lo usa tr() de i18n/config.js, que recibe el idioma como segundo argumento).
export function trIdioma(texto, lang, ...resto) {
    return traducir(idiomaValido(lang), texto, resto);
}

// Con un idioma y un contexto explícitos (lo usa trEn de composables/useLocale.js).
export function trIdiomaEn(contexto, texto, lang, ...resto) {
    const nombre = typeof contexto === 'string' && NOMBRE_DE_CONTEXTO.test(contexto) ? contexto : undefined;
    return traducir(idiomaValido(lang), texto, resto, nombre);
}
