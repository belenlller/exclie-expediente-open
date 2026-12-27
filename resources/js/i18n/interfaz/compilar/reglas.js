// Reglas compartidas del idioma de la interfaz.
//
// Las usan dos lados que deben calcular exactamente la misma llave para cada texto:
//   - el catálogo (tools/i18n/extraer.mjs), que mide y lista los textos del código;
//   - el compilador (compilar/plantilla.js y compilar/vite.js), que envuelve en la traducción los textos que tienen
//     llave en un diccionario.
// Vive dentro de resources/ porque también lo importa vite.config.js.
// No lo importa la aplicación del navegador.

export const LETRA = /[A-Za-zÀ-ÿ]/;
export const MARCA_FUERTE = /[áéíóúñüÁÉÍÓÚÑÜ¿¡]/;

// Llave de un texto: espacios (incluido el no separable) colapsados y recortados.
export function normalizar(s) {
    return s.replace(/\s+/g, ' ').trim();
}

// Área: carpeta de primer nivel bajo Pages/V2 o Components/V2 (la capa «V2» no agrupa nada).
// `r` es la ruta relativa a la raíz del repositorio, con «/».
export function areaDe(r) {
    const s = r.replace(/^resources\/js\//, '').split('/');
    if (s[0] === 'Pages' || s[0] === 'Components') {
        const rest = s[1] === 'V2' ? s.slice(2) : s.slice(1);
        return rest.length > 1 ? `${s[0]}/${rest[0]}` : `${s[0]} (raíz)`;
    }
    if (s[0] === 'Modules' && s[1] === 'Specialties') {
        return s.length > 3 ? `Specialties/${s[2]}` : 'Specialties (raíz)';
    }
    if (s.length === 1) return 'otros (raíz de resources/js)';
    return s[0];
}

// Grupo de usuarios que ve el texto.
export function grupoDe(r) {
    if (/^resources\/js\/Pages\/V2\/(PatientPortal|Portal)\//.test(r)) return 'paciente';
    if (/^resources\/js\/Pages\/Public\//.test(r)) return 'paciente';
    if (/^resources\/js\/(Pages|Components)\/V2\/Admin\//.test(r)) return 'admin';
    return 'medico';
}

// Nombre del archivo de diccionario de un área: «Pages/Patients» → «pages-patients», «Components (raíz)» →
// «components-raiz», «otros (raíz de resources/js)» → «otros». El diccionario compartido se llama «comun».
export const AREA_COMUN = 'comun';
export function archivoDeArea(area) {
    if (/^otros /.test(area)) return 'otros';
    return area
        .normalize('NFD').replace(/[̀-ͯ]/g, '')
        .replace(/\s*\((raiz)\)/i, '-$1')
        .replace(/[/\s]+/g, '-')
        .toLowerCase();
}

// Archivos que el mecanismo no toca, ni al compilar ni al registrar áreas: traducen con tr() (useLocale).
export const EXCLUIDOS = new Set([
    'resources/js/Pages/V2/Settings/Index.vue',
    'resources/js/Components/Sakai/ContentCard.vue',
]);

// Atributos estáticos cuyo valor es texto para una persona (tipo b del catálogo).
export const ATRIBUTOS_TEXTO = /^(label|title|placeholder|hint|text|alt|aria-label|aria-description|aria-placeholder|aria-roledescription|aria-valuetext|tooltip|subtitle|no-data-text|loading-text|empty-text|items-per-page-text|search-placeholder|result-title|create-label|form-title|action-text|success-label|suffix|prefix|message|messages|error-messages|description|caption|header|heading|legend|confirm-text|cancel-text|ok-text|close-text|button-text|summary|data-tooltip|tooldescription|toolname-label|value-label|.*-(label|text|title|placeholder|hint|message|tooltip|description))$/i;
export const ATRIBUTOS_NO_TEXTO = /^(thumb-label|hide-details|persistent-hint|persistent-placeholder|single-line|class|style|id|key|ref|is|name|type|href|src|to|for|icon|prepend-icon|append-icon|prepend-inner-icon|append-inner-icon|color|bg-color|base-color|variant|density|size|rounded|elevation|width|height|max-width|min-width|max-height|min-height|location|transition|target|rel|role|accept|autocomplete|inputmode|lang|dir|xmlns|viewBox|d|fill|stroke|data-testid|v-slot|slot|item-title|item-value|item-text|tabindex|method|action|pattern|mask|model-value|value|layout|order|align|justify|cols|sm|md|lg|xl|offset|theme|position|z-index|loading|data-.*|aria-(hidden|expanded|pressed|current|busy|invalid|controls|labelledby|describedby|live|selected|checked|disabled|haspopup|modal|orientation|level|setsize|posinset|atomic|relevant))$/i;

export function esAtributoDeTexto(nombre) {
    return ATRIBUTOS_TEXTO.test(nombre) && !ATRIBUTOS_NO_TEXTO.test(nombre);
}

// Etiquetas cuyo contenido no es texto de interfaz (iconos, código).
export const ETIQUETAS_SIN_TEXTO = new Set(['v-icon', 'VIcon', 'i', 'code', 'pre', 'kbd', 'style', 'script', 'svg', 'path', 'math']);

// Además, el compilador no traduce el contenido de estas, porque ahí el texto es un dato: el de <textarea> es su valor
// inicial y el de <option> sin `value` es lo que se envía.
export const ETIQUETAS_CON_DATO = new Set(['textarea', 'option', 'title']);

// Contexto de una palabra con dos sentidos (resources/js/i18n/interfaz/index.js): en la plantilla, la directiva
// `v-contexto:<nombre>`; en el script, trEn('<nombre>'); en el diccionario, el bloque '@<nombre>'.
export const DIRECTIVA_CONTEXTO = 'contexto';
export const NOMBRE_DE_CONTEXTO = /^[a-z][a-z0-9-]*$/;

// Renglón donde empieza el texto visible de un nodo de texto de la plantilla (salta los espacios y saltos del principio).
// El catálogo y la transformación lo calculan igual para poder emparejar cada texto envuelto con su entrada.
export function lineaDeTexto(nodo) {
    const fuente = nodo.loc.source;
    const off = fuente.search(/\S/);
    const antes = fuente.slice(0, Math.max(off, 0));
    return nodo.loc.start.line + (antes.match(/\n/g) || []).length;
}

// Huecos {0}, {1}… de una llave, ordenados (sirve para comparar una frase con su traducción).
export function huecos(texto) {
    return (String(texto).match(/\{\d+\}/g) || []).sort();
}

// Llave de una corrida de la plantilla: textos (tipo 2) e interpolaciones (tipo 5) consecutivos; los comentarios
// (tipo 3) no cortan la corrida. Devuelve { llave, partes, args } o null si la corrida no tiene letras.
//   partes: los textos crudos entre interpolaciones (siempre args.length + 1 elementos)
//   args:   el código fuente de cada interpolación
export function corridaDePlantilla(nodos) {
    const partes = [''];
    const args = [];
    let hayTexto = false;
    for (const x of nodos) {
        if (x.type === 2) {
            partes[partes.length - 1] += x.content;
            if (LETRA.test(x.content)) hayTexto = true;
        } else if (x.type === 5) {
            args.push(x.content?.content ?? '');
            partes.push('');
        }
    }
    if (!hayTexto) return null;
    let texto = partes[0];
    args.forEach((_, i) => { texto += `{${i}}${partes[i + 1]}`; });
    return { llave: normalizar(texto), partes, args };
}
