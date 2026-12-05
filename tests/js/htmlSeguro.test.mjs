// Pruebas del saneado de HTML que se pinta con v-html (resources/js/Utils/htmlSeguro.js).
// Correr con: node --test tests/js/htmlSeguro.test.mjs
//
// Dos partes:
// 1. En Node, sin DOM: el markdown (función pura) y que el saneado de órdenes falle cerrado si no hay DOM.
// 2. En Chrome sin ventana (puppeteer, ya instalado): el DOMPurify y el Quill 1.3.7 reales de node_modules, con el
//    módulo tal cual. Cada carga hostil se mete al DOM vivo y se comprueba que no corrió nada. Si no hay Chrome en el
//    equipo, esa parte se omite y lo dice (variable CHROME_PATH para indicar uno).
// Todos los datos son ficticios.
import test from 'node:test'
import assert from 'node:assert/strict'
import fs from 'node:fs'
import os from 'node:os'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { escaparHtml, markdownSeguro, htmlOrdenSeguro } from '../../resources/js/Utils/htmlSeguro.js'

const RAIZ = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')

// Copia literal de la función que había en Consultations/Show.vue:240-249 y ConsultationFormV2.vue:267-276 antes del
// cambio. Sirve de referencia: con texto sin caracteres especiales de HTML, la salida nueva debe ser idéntica.
const markdownAnterior = (text) => {
    if (!text) return ''
    let html = text
    html = html.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
    html = html.replace(/^\s*-\s+(.*)$/gm, '<li>$1</li>')
    html = html.replace(/(<li>.*<\/li>\n?)+/g, '<ul class="list-disc pl-5 space-y-1">$&</ul>')
    html = html.replace(/^###\s?(.*)$/gm, '<h3 class="text-base font-semibold mt-4 mb-2">$1</h3>')
    html = html.replace(/^##\s?(.*)$/gm, '<h2 class="text-lg font-semibold mt-4 mb-2">$1</h2>')
    return html.replace(/\n/g, '<br>')
}

const NOTAS_LEGITIMAS = [
    '**Pregunta:** ¿Conviene ajustar la dosis?\n**Respuesta:** Sí, con vigilancia.',
    '## Recomendación\n- Mantener la dosis actual\n- Revisar función renal\n### Seguimiento\nControl en 3 meses.',
    '### Diferenciales\n1. Primera opción\n2. Segunda opción\n\n**Nota:** sin cambios.',
    'Texto plano sin formato',
    '- uno\n- dos\n\n- tres',
]

const HOSTILES_MARKDOWN = [
    '<img src=x onerror="window.__xss=1">',
    '**<script>window.__xss=1</script>**',
    '"><svg onload="window.__xss=1">',
    '- <a href="javascript:window.__xss=1">clic</a>',
    '## <iframe srcdoc="<script>parent.__xss=1</script>"></iframe>',
    "<div style=\"background:url('https://evil.example/x')\">x</div>",
]

// ───────────────────────────── 1. Node, sin DOM ─────────────────────────────

test('escaparHtml escapa los cinco caracteres de HTML', () => {
    assert.equal(escaparHtml(`<a href="x" title='y'>&</a>`), '&lt;a href=&quot;x&quot; title=&#39;y&#39;&gt;&amp;&lt;/a&gt;')
    assert.equal(escaparHtml(null), '')
    assert.equal(escaparHtml(undefined), '')
    assert.equal(escaparHtml(42), '42')
})

test('markdownSeguro conserva negritas, listas y encabezados igual que antes', () => {
    assert.equal(markdownSeguro('**uno**'), '<strong>uno</strong>')
    assert.match(markdownSeguro('- a\n- b'), /^<ul class="list-disc pl-5 space-y-1"><li>a<\/li>/)
    for (const t of NOTAS_LEGITIMAS) assert.equal(markdownSeguro(t), markdownAnterior(t), `cambió la salida de: ${t}`)
})

test('markdownSeguro convierte el HTML que venga en el texto en texto visible', () => {
    // Las únicas etiquetas posibles son las que genera el propio markdown, con sus clases fijas.
    const PROPIAS = /<strong>|<\/strong>|<ul class="list-disc pl-5 space-y-1">|<\/ul>|<li>|<\/li>|<h2 class="text-lg font-semibold mt-4 mb-2">|<h3 class="text-base font-semibold mt-4 mb-2">|<\/h[23]>|<br>/g
    for (const t of HOSTILES_MARKDOWN) {
        const html = markdownSeguro(t)
        assert.doesNotMatch(html, /<(img|script|svg|a|iframe|div)\b/i, `quedó una etiqueta activa en: ${html}`)
        assert.doesNotMatch(html.replace(PROPIAS, ''), /</, `quedó una etiqueta ajena en: ${html}`)
    }
    assert.equal(markdownSeguro('**<b>x</b>**'), '<strong>&lt;b&gt;x&lt;/b&gt;</strong>')
    assert.equal(markdownSeguro('A & B < C'), 'A &amp; B &lt; C')
})

test('markdownSeguro con vacío o valores raros devuelve cadena', () => {
    assert.equal(markdownSeguro(''), '')
    assert.equal(markdownSeguro(null), '')
    assert.equal(markdownSeguro(undefined), '')
    assert.equal(markdownSeguro(7), '7')
    assert.equal(markdownSeguro({ a: 1 }), '')
})

test('htmlOrdenSeguro sin DOM falla cerrado: devuelve texto escapado, nunca el HTML crudo', () => {
    assert.equal(typeof globalThis.document, 'undefined', 'esta parte corre sin DOM')
    const html = htmlOrdenSeguro('<p>ok</p><img src=x onerror=alert(1)>')
    assert.doesNotMatch(html, /<img|<p>/)
    assert.match(html, /&lt;img/)
    assert.equal(htmlOrdenSeguro(null), '')
    assert.equal(htmlOrdenSeguro(['<p>x</p>']), '')
})

// ─────────────────────── 2. Chrome sin ventana, DOM real ───────────────────────

const ORIGEN = 'http://htmlseguro.prueba'
const ARCHIVOS = {
    '/htmlSeguro.js': path.join(RAIZ, 'resources/js/Utils/htmlSeguro.js'),
    '/dompurify.mjs': path.join(RAIZ, 'node_modules/dompurify/dist/purify.es.mjs'),
    '/quill.js': path.join(RAIZ, 'node_modules/quill/dist/quill.js'),
}
const PAGINA = `<!doctype html><meta charset="utf-8"><body><div id="vivo"></div><div id="editor"></div>
<script type="importmap">{"imports":{"dompurify":"/dompurify.mjs"}}</script>
<script src="/quill.js"></script>
<script type="module">import * as m from '/htmlSeguro.js'; window.__m = m; window.__listo = true;</script>`

function buscarChrome() {
    const candidatos = [process.env.CHROME_PATH, '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', '/usr/bin/google-chrome', '/usr/bin/chromium']
    return candidatos.find((c) => c && fs.existsSync(c)) || null
}

async function abrirNavegador() {
    let puppeteer
    try {
        puppeteer = (await import('puppeteer')).default
    } catch (e) {
        return { razon: `puppeteer no disponible: ${e.message}` }
    }
    const executablePath = buscarChrome()
    try {
        const perfil = fs.mkdtempSync(path.join(os.tmpdir(), 'htmlseguro-'))
        const navegador = await puppeteer.launch({
            headless: true, executablePath: executablePath || undefined, userDataDir: perfil,
            args: ['--no-first-run', '--no-default-browser-check', '--disable-extensions'],
        })
        const pagina = await navegador.newPage()
        await pagina.setRequestInterception(true)
        pagina.on('request', (req) => {
            const url = new URL(req.url())
            if (url.origin !== ORIGEN) return req.respond({ status: 404, body: '' }) // nada sale a la red
            if (url.pathname === '/') return req.respond({ status: 200, contentType: 'text/html; charset=utf-8', body: PAGINA })
            const archivo = ARCHIVOS[url.pathname]
            if (!archivo) return req.respond({ status: 404, body: '' })
            return req.respond({ status: 200, contentType: 'text/javascript; charset=utf-8', body: fs.readFileSync(archivo, 'utf8') })
        })
        await pagina.goto(`${ORIGEN}/`)
        await pagina.waitForFunction('window.__listo === true && typeof window.Quill === "function"', { timeout: 10000 })
        return { navegador, pagina, perfil }
    } catch (e) {
        return { razon: `no pude abrir Chrome (${executablePath || 'el de puppeteer'}): ${e.message.split('\n')[0]}` }
    }
}

// Mete HTML al DOM vivo, espera a que carguen o fallen imágenes y SVG, y dice si corrió algo.
const PINTAR_Y_VIGILAR = async (html) => {
    window.__xss = undefined
    const vivo = document.getElementById('vivo')
    vivo.innerHTML = html
    await new Promise((r) => setTimeout(r, 150))
    for (const el of vivo.querySelectorAll('*')) el.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }))
    // Se hace clic solo en enlaces que no navegarían a otro sitio (los javascript: que hubieran sobrevivido).
    for (const a of vivo.querySelectorAll('a')) if (!/^\s*(https?|mailto|tel):/i.test(a.getAttribute('href') || '')) a.click()
    await new Promise((r) => setTimeout(r, 50))
    const corrio = window.__xss !== undefined || window.parent.__xss !== undefined
    vivo.innerHTML = ''
    return corrio
}

const HOSTILES_ORDEN = [
    '<img src=x onerror="window.__xss=1">',
    '<script>window.__xss=1</script><p>ok</p>',
    '<a href="javascript:window.__xss=1">clic</a>',
    '<a href=" JaVaScRiPt:window.__xss=1">clic</a>',
    '<a href="data:text/html,<script>parent.__xss=1</script>">clic</a>',
    '<p onclick="window.__xss=1" onmouseover="window.__xss=1">texto</p>',
    '<svg onload="window.__xss=1"><circle r="4"></circle></svg>',
    '<svg><script>window.__xss=1</script></svg>',
    '<math><mtext><table><mglyph><style><img src=x onerror="window.__xss=1">',
    '<noscript><p title="</noscript><img src=x onerror=window.__xss=1>">',
    '<iframe src="javascript:parent.__xss=1"></iframe>',
    '<iframe srcdoc="<script>parent.__xss=1</script>"></iframe>',
    '<object data="javascript:window.__xss=1"></object><embed src="javascript:window.__xss=1">',
    '<form action="https://evil.example/"><input name="x" autofocus onfocus="window.__xss=1"><button>Enviar</button></form>',
    '<details open ontoggle="window.__xss=1">x</details>',
    '<template><img src=x onerror="window.__xss=1"></template>',
    '<body onload="window.__xss=1"><p>x</p>',
    '<video><source onerror="window.__xss=1"></video><audio src=x onerror="window.__xss=1"></audio>',
    '<img src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIG9ubG9hZD0id2luZG93Ll9feHNzPTEiLz4=">',
]

test('en Chrome: DOMPurify y Quill reales', async (t) => {
    const nav = await abrirNavegador()
    if (!nav.pagina) {
        t.skip(`se omite la parte de navegador: ${nav.razon}`)
        return
    }
    const { navegador, pagina, perfil } = nav
    const orden = (html) => pagina.evaluate((h) => window.__m.htmlOrdenSeguro(h), html)
    const markdown = (texto) => pagina.evaluate((h) => window.__m.markdownSeguro(h), texto)
    const corre = (html) => pagina.evaluate(PINTAR_Y_VIGILAR, html)

    try {
        await t.test('control: la prueba sí detecta un script que corre', async () => {
            assert.equal(await corre('<img src=x onerror="window.__xss=1">'), true)
        })

        await t.test('ninguna carga hostil de orden corre ni deja etiquetas o atributos activos', async () => {
            for (const h of HOSTILES_ORDEN) {
                const limpio = await orden(h)
                assert.equal(await corre(limpio), false, `corrió script con: ${h} → ${limpio}`)
                assert.doesNotMatch(limpio, /<(script|svg|math|iframe|object|embed|form|input|button|style|template|video|audio|source|details|noscript|body)\b/i, `etiqueta prohibida en: ${limpio}`)
                assert.doesNotMatch(limpio, /\son[a-z]+\s*=/i, `atributo de evento en: ${limpio}`)
                assert.doesNotMatch(limpio, /javascript:|data:text/i, `URL activa en: ${limpio}`)
            }
        })

        await t.test('ninguna carga hostil de markdown corre', async () => {
            for (const h of HOSTILES_MARKDOWN) assert.equal(await corre(await markdown(h)), false, `corrió script con: ${h}`)
        })

        await t.test('estilos: solo formato de texto, sin url(), sin posición y sin negativos', async () => {
            assert.equal(await orden('<p style="color: red; background-image: url(https://evil.example/x)">a</p>'), '<p style="color: red">a</p>')
            assert.equal(await orden('<div style="position:fixed;top:0;left:0;z-index:9999">a</div>'), '<div>a</div>')
            assert.equal(await orden('<p style="margin-top:-500px;font-weight:bold">a</p>'), '<p style="font-weight:bold">a</p>')
            assert.equal(await orden('<p style="color: expression(alert(1))">a</p>'), '<p>a</p>')
            assert.equal(await orden('<p style="color: re\\64">a</p>'), '<p>a</p>')
            assert.equal(await orden('<p style="text-align: center;">a</p>'), '<p style="text-align: center;">a</p>')
        })

        await t.test('clases: solo las de Quill (ql-*); id y name fuera', async () => {
            assert.equal(await orden('<p class="v-overlay position-fixed ql-align-center">a</p>'), '<p class="ql-align-center">a</p>')
            assert.equal(await orden('<p class="position-fixed">a</p>'), '<p>a</p>')
            assert.equal(await orden('<p id="app" name="x">a</p>'), '<p>a</p>')
        })

        await t.test('enlaces e imágenes: solo http(s), correo y teléfono; imágenes solo incrustadas', async () => {
            assert.equal(await orden('<a href="https://example.org/" target="_self">a</a>'), '<a href="https://example.org/" target="_blank" rel="noopener noreferrer">a</a>')
            assert.equal(await orden('<a href="/v2/patients/1">a</a>'), '<a>a</a>')
            assert.equal(await orden('<a href="mailto:x@example.org">a</a>'), '<a href="mailto:x@example.org" target="_blank" rel="noopener noreferrer">a</a>')
            assert.equal(await orden('<img src="https://evil.example/rastreo.png">'), '<img>')
            const png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='
            assert.equal(await orden(`<img src="${png}" alt="x">`), `<img src="${png}" alt="x">`)
        })

        await t.test('todo lo que produce Quill 1.3.7 con la barra de MedicalOrderManager sale idéntico', async () => {
            const quillHtml = await pagina.evaluate(() => {
                const q = new window.Quill('#editor', {})
                // Formatos de la barra de MedicalOrderManager (encabezados, negritas, cursivas, subrayado, tachado,
                // listas, sangría, alineación) y lo que puede entrar pegando (color, fondo, enlace).
                q.setContents([
                    { insert: 'Laboratorio de control' }, { insert: '\n', attributes: { header: 2 } },
                    { insert: 'Biometría hemática', attributes: { bold: true } }, { insert: ' y ' },
                    { insert: 'química sanguínea', attributes: { italic: true } }, { insert: ', ' },
                    { insert: 'perfil', attributes: { underline: true } }, { insert: ' ' },
                    { insert: 'EGO', attributes: { strike: true } }, { insert: '\n' },
                    { insert: 'Glucosa en ayuno' }, { insert: '\n', attributes: { list: 'ordered' } },
                    { insert: 'Repetir en 3 meses' }, { insert: '\n', attributes: { list: 'ordered', indent: 1 } },
                    { insert: 'Perfil de lípidos' }, { insert: '\n', attributes: { list: 'bullet' } },
                    { insert: 'Ayuno de 8 horas', attributes: { color: '#e60000', background: '#ffff00' } }, { insert: '\n', attributes: { align: 'center' } },
                    { insert: 'Derecha' }, { insert: '\n', attributes: { align: 'right' } },
                    { insert: 'Justificado' }, { insert: '\n', attributes: { align: 'justify', indent: 2 } },
                    { insert: 'Título 1' }, { insert: '\n', attributes: { header: 1 } },
                    { insert: 'Título 3' }, { insert: '\n', attributes: { header: 3 } },
                    { insert: 'Indicaciones', attributes: { link: 'https://example.org/preparacion' } }, { insert: '\n' },
                    { insert: '\n' },
                ])
                return q.root.innerHTML
            })
            assert.match(quillHtml, /<ol>/)
            assert.match(quillHtml, /ql-indent-1/)
            assert.match(quillHtml, /ql-align-center/)
            assert.match(quillHtml, /style="/)
            assert.match(quillHtml, /rel="noopener noreferrer"/)
            assert.equal(await orden(quillHtml), quillHtml)
        })

        await t.test('una orden de v1 con tabla y formato conserva su texto y estructura', async () => {
            const v1 = '<p style="text-align:center"><font color="#003399" face="Arial" size="3"><b>ORDEN DE ESTUDIOS</b></font></p>'
                + '<table border="1" cellpadding="2" cellspacing="0" width="100%"><thead><tr><th colspan="2">Estudio</th></tr></thead>'
                + '<tbody><tr><td valign="top">Radiografía</td><td align="center">Tórax PA</td></tr></tbody></table>'
                + '<ul><li>Uno</li></ul><p class="MsoNormal">Fin<br>de la orden</p>'
            const limpio = await orden(v1)
            const texto = (h) => pagina.evaluate((x) => { const d = document.createElement('div'); d.innerHTML = x; return d.textContent }, h)
            assert.equal(await texto(limpio), await texto(v1))
            for (const parte of ['<table border="1" cellpadding="2" cellspacing="0" width="100%">', '<th colspan="2">', '<td valign="top">', '<td align="center">', '<font color="#003399" face="Arial" size="3"><b>', '<p style="text-align:center">', '<ul><li>Uno</li></ul>', 'Fin<br>de la orden']) {
                assert.ok(limpio.includes(parte), `se perdió ${parte} en: ${limpio}`)
            }
        })

        await t.test('es idempotente', async () => {
            for (const h of [...HOSTILES_ORDEN, '<p class="ql-align-center"><strong>a</strong></p>']) {
                const una = await orden(h)
                assert.equal(await orden(una), una)
            }
        })
    } finally {
        await navegador.close()
        fs.rmSync(perfil, { recursive: true, force: true })
    }
})
