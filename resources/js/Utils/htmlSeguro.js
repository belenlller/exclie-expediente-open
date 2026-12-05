// HTML seguro para v-html (verificación «HTML sin sanear», 2026-11-28).
//
// Todo lo que se pinta como HTML y lo escribió un usuario, un paciente o un modelo de IA pasa por aquí:
// - markdownSeguro: texto con el markdown mínimo de las respuestas de IA (negritas, listas, ## y ###). Primero escapa
//   y luego convierte, así que el texto nunca trae etiquetas propias. Función pura, no necesita DOM.
// - htmlOrdenSeguro: HTML enriquecido de órdenes médicas (editor Quill 1.3.7 y órdenes migradas de v1). DOMPurify con
//   lista blanca de formato; estilos solo de texto, sin url() ni posición; clases solo de Quill (ql-*); enlaces solo
//   http(s), correo y teléfono; imágenes solo incrustadas (data:image rasterizada). Sin DOM falla cerrado: devuelve
//   el texto escapado, nunca el HTML crudo.
// La prueba de inventario (tests/Unit/Security/HtmlSinSanearInventoryTest.php) exige que todo v-html, innerHTML y
// la carga del editor Quill pasen por estas funciones; tests/js/htmlSeguro.test.mjs prueba el saneado en Chrome.
import DOMPurify from 'dompurify';

const ESCAPES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };

function comoTexto(valor) {
    if (typeof valor === 'string') return valor;
    if (typeof valor === 'number' || typeof valor === 'boolean') return String(valor);
    return '';
}

export function escaparHtml(valor) {
    return comoTexto(valor).replace(/[&<>"']/g, (c) => ESCAPES[c]);
}

// Mismas reglas que tenían las copias locales de markdownToHtml (Consultations/Show.vue y ConsultationFormV2.vue),
// aplicadas sobre el texto ya escapado: con texto normal la salida es idéntica a la de antes.
export function markdownSeguro(texto) {
    const crudo = comoTexto(texto);
    if (!crudo) return '';
    let html = escaparHtml(crudo);
    html = html.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
    html = html.replace(/^\s*-\s+(.*)$/gm, '<li>$1</li>');
    html = html.replace(/(<li>.*<\/li>\n?)+/g, '<ul class="list-disc pl-5 space-y-1">$&</ul>');
    html = html.replace(/^###\s?(.*)$/gm, '<h3 class="text-base font-semibold mt-4 mb-2">$1</h3>');
    html = html.replace(/^##\s?(.*)$/gm, '<h2 class="text-lg font-semibold mt-4 mb-2">$1</h2>');
    return html.replace(/\n/g, '<br>');
}

// Formato que produce la barra del editor de órdenes (y lo que Quill conserva al pegar) más lo que traían las órdenes
// de v1 (tablas, <font>). Nada de formularios, multimedia, SVG, MathML, iframes, estilos en bloque ni scripts.
const ETIQUETAS = [
    'p', 'br', 'div', 'span', 'font', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'sub', 'sup', 'small',
    'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ol', 'ul', 'li', 'blockquote', 'pre', 'code', 'hr',
    'table', 'caption', 'colgroup', 'col', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'a', 'img',
];
const ATRIBUTOS = [
    'class', 'style', 'href', 'target', 'rel', 'src', 'alt', 'title', 'colspan', 'rowspan', 'span', 'align', 'valign',
    'width', 'height', 'border', 'cellpadding', 'cellspacing', 'color', 'face', 'size', 'start', 'type', 'spellcheck',
];

// Propiedades de formato de texto y de tabla. Fuera: position, top/left, z-index, display, transform, background
// (acepta url()), content, filter, etc.
const PROPIEDADES_CSS = new Set([
    'color', 'background-color', 'text-align', 'text-decoration', 'text-decoration-line', 'font-weight', 'font-style',
    'font-size', 'font-family', 'line-height', 'text-indent', 'vertical-align', 'white-space', 'list-style-type',
    'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
    'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
    'width', 'height', 'border', 'border-top', 'border-right', 'border-bottom', 'border-left',
    'border-color', 'border-style', 'border-width', 'border-collapse',
]);
// url(), escapes, comentarios, expresiones y funciones que cargan recursos; y valores negativos (que permitirían
// encimar la orden sobre el resto de la pantalla).
const VALOR_CSS_PROHIBIDO = /[\\<>{}]|\/\*|url\s*\(|image-set|image\s*\(|expression|@import|javascript:|var\s*\(|attr\s*\(|env\s*\(/i;
const NEGATIVO = /(^|[\s,(])-\s*\.?\d/;

function filtrarEstilo(valor) {
    const declaraciones = String(valor).split(';').map((d) => d.trim()).filter(Boolean);
    const buenas = declaraciones.filter((d) => {
        const i = d.indexOf(':');
        if (i < 1) return false;
        const propiedad = d.slice(0, i).trim().toLowerCase();
        const v = d.slice(i + 1).trim();
        return PROPIEDADES_CSS.has(propiedad) && v !== '' && !VALOR_CSS_PROHIBIDO.test(v) && !NEGATIVO.test(v);
    });
    if (buenas.length === 0) return null;
    // Sin cambios, se deja el texto tal cual (así lo que produjo Quill sale idéntico).
    return buenas.length === declaraciones.length ? valor : buenas.join('; ');
}

const CLASE_QUILL = /^ql-[a-z0-9-]+$/;
const ENLACE_PERMITIDO = /^(https?:|mailto:|tel:)/i;
const IMAGEN_INCRUSTADA = /^data:image\/(png|jpe?g|gif|webp);base64,[a-z0-9+/=\s]+$/i;

let purificador = null;

function obtenerPurificador() {
    if (purificador) return purificador;
    // Instancia propia: los ganchos no afectan al DOMPurify que usan los chats de IA.
    const inst = DOMPurify(typeof window !== 'undefined' ? window : undefined);
    if (inst.isSupported) {
        inst.addHook('uponSanitizeAttribute', (nodo, datos) => {
            const nombre = datos.attrName;
            const valor = String(datos.attrValue ?? '');
            if (nombre === 'style') {
                const filtrado = filtrarEstilo(valor);
                if (filtrado === null) datos.keepAttr = false;
                else datos.attrValue = filtrado;
            } else if (nombre === 'class') {
                const tokens = valor.split(/\s+/).filter(Boolean);
                const quill = tokens.filter((t) => CLASE_QUILL.test(t));
                if (quill.length === 0) datos.keepAttr = false;
                else if (quill.length !== tokens.length) datos.attrValue = quill.join(' ');
            } else if (nombre === 'href') {
                if (!ENLACE_PERMITIDO.test(valor.trim())) datos.keepAttr = false;
            } else if (nombre === 'src') {
                if (nodo.nodeName !== 'IMG' || !IMAGEN_INCRUSTADA.test(valor.trim())) datos.keepAttr = false;
            }
        });
        inst.addHook('afterSanitizeAttributes', (nodo) => {
            if (nodo.nodeName !== 'A') return;
            if (nodo.hasAttribute('href')) {
                if (nodo.getAttribute('target') !== '_blank') nodo.setAttribute('target', '_blank');
                if (nodo.getAttribute('rel') !== 'noopener noreferrer') nodo.setAttribute('rel', 'noopener noreferrer');
            } else {
                nodo.removeAttribute('target');
                nodo.removeAttribute('rel');
            }
        });
    }
    purificador = inst;
    return inst;
}

export function htmlOrdenSeguro(html) {
    const crudo = comoTexto(html);
    if (!crudo) return '';
    const inst = obtenerPurificador();
    if (!inst.isSupported) return escaparHtml(crudo);
    return inst.sanitize(crudo, {
        ALLOWED_TAGS: ETIQUETAS,
        ALLOWED_ATTR: ATRIBUTOS,
        ALLOW_UNKNOWN_PROTOCOLS: false,
    });
}
