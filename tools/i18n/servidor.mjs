// Medición aproximada del texto en español del lado del servidor (app/, resources/views/, lang/,
// y las fuentes de catálogos config/ y database/). La llama extraer.mjs; devuelve Markdown.
//
// Patrón usado (se repite en RESUMEN.md):
//  - PHP (app/, config/, database/seeders): un lector de cadenas '…' y "…" que salta comentarios
//    (//, #, /* */). Cuenta la cadena como «español visible» si tiene acento, ñ, ¿ o ¡, o si tiene
//    dos o más palabras, empieza con mayúscula y lleva una palabra funcional del español
//    (de, la, el, para, con, sin, por, que, en…). Cadenas de más de 300 caracteres se cuentan aparte
//    (instrucciones para la IA, plantillas largas).
//  - Blade (resources/views/): quita {{-- --}}, <script>, <style>, @php…@endphp, {{ }}, {!! !!} y
//    directivas @…; cuenta los trozos de texto entre etiquetas y los atributos title/alt/placeholder/
//    aria-label con el mismo criterio de español, y además las cadenas PHP con acento dentro de {{ }}.
//  - lang/: número de llaves por archivo (JSON) y de cadenas (PHP).

import fs from 'node:fs';
import path from 'node:path';

const MARCA = /[áéíóúñüÁÉÍÓÚÑÜ¿¡]/;
const FUNCIONALES = /(^|[^a-záéíóúñ])(de|la|el|los|las|del|para|con|sin|por|una|que|en|se|no|su|al|es|está)([^a-záéíóúñ]|$)/i;

function esEspanol(s) {
    const t = s.replace(/\s+/g, ' ').trim();
    if (!/[A-Za-zÀ-ÿ]/.test(t)) return false;
    if (/^[a-z0-9_.:\-\/\\*]+$/i.test(t)) return MARCA.test(t) && !/[\/\\_]/.test(t); // llaves, rutas, clases
    if (MARCA.test(t)) return true;
    return t.split(' ').length >= 2 && /^[¿¡"(]?[A-ZÁÉÍÓÚÑ]/.test(t) && FUNCIONALES.test(t);
}

function listar(dir, re) {
    const out = [];
    if (!fs.existsSync(dir)) return out;
    (function w(d) {
        for (const e of fs.readdirSync(d, { withFileTypes: true }).sort((a, b) => (a.name < b.name ? -1 : a.name > b.name ? 1 : 0))) {
            const p = path.join(d, e.name);
            if (e.isDirectory()) w(p);
            else if (re.test(e.name)) out.push(p);
        }
    })(dir);
    return out;
}

// Cadenas de un archivo PHP (sin comentarios). Devuelve [{ s, linea }].
function cadenasPhp(src) {
    const out = [];
    let i = 0;
    let linea = 1;
    const N = src.length;
    // salta el HTML fuera de <?php … ?>
    let enPhp = false;
    while (i < N) {
        if (!enPhp) {
            const j = src.indexOf('<?php', i);
            const k = src.indexOf('<?=', i);
            const sig = [j, k].filter((x) => x >= 0).sort((a, b) => a - b)[0];
            if (sig === undefined) break;
            for (let x = i; x < sig; x++) if (src[x] === '\n') linea++;
            i = sig + (sig === j ? 5 : 3);
            enPhp = true;
            continue;
        }
        const c = src[i];
        if (c === '\n') { linea++; i++; continue; }
        if (c === '?' && src[i + 1] === '>') { enPhp = false; i += 2; continue; }
        if ((c === '/' && src[i + 1] === '/') || c === '#') {
            while (i < N && src[i] !== '\n') i++;
            continue;
        }
        if (c === '/' && src[i + 1] === '*') {
            const fin = src.indexOf('*/', i + 2);
            const hasta = fin < 0 ? N : fin + 2;
            for (let x = i; x < hasta; x++) if (src[x] === '\n') linea++;
            i = hasta;
            continue;
        }
        if (c === "'" || c === '"') {
            const l0 = linea;
            let j = i + 1;
            let s = '';
            while (j < N && src[j] !== c) {
                if (src[j] === '\\' && j + 1 < N) { s += src[j + 1]; j += 2; continue; }
                if (src[j] === '\n') linea++;
                s += src[j];
                j++;
            }
            out.push({ s, linea: l0 });
            i = j + 1;
            continue;
        }
        if (c === '<' && src.startsWith('<<<', i)) {
            // heredoc / nowdoc
            const m = /^<<<\s*['"]?([A-Za-z_][A-Za-z0-9_]*)['"]?\n/.exec(src.slice(i, i + 80));
            if (m) {
                const cierre = new RegExp(`\\n\\s*${m[1]}\\b`);
                const resto = src.slice(i + m[0].length);
                const mm = cierre.exec(resto);
                const cuerpo = mm ? resto.slice(0, mm.index) : resto;
                out.push({ s: cuerpo, linea: linea + 1, heredoc: true });
                const total = m[0].length + cuerpo.length;
                for (let x = i; x < i + total; x++) if (src[x] === '\n') linea++;
                i += total;
                continue;
            }
        }
        i++;
    }
    return out;
}

function grupoApp(rel) {
    const s = rel.split('/');
    if (s[1] === 'Http' && s.length > 3) return `app/Http/${s[2]}`;
    return s.length > 2 ? `app/${s[1]}` : 'app (raíz)';
}

function medirPhp(raiz, carpeta, agrupar) {
    const filas = new Map();
    let largas = 0;
    let lineasLargas = 0;
    for (const abs of listar(path.join(raiz, carpeta), /\.php$/)) {
        const rel = path.relative(raiz, abs).split(path.sep).join('/');
        if (rel.endsWith('.blade.php')) continue;
        const src = fs.readFileSync(abs, 'utf8');
        const g = agrupar(rel);
        const f = filas.get(g) || { archivos: 0, archivosEs: 0, cadenas: 0, lineas: new Set(), traducidas: 0 };
        f.archivos++;
        let alguna = false;
        for (const { s, linea } of cadenasPhp(src)) {
            if (!esEspanol(s)) continue;
            if (s.length > 300) { largas++; lineasLargas += s.split('\n').length; continue; }
            f.cadenas++;
            f.lineas.add(`${rel}:${linea}`);
            alguna = true;
        }
        f.traducidas += (src.match(/(^|[^\w$>])(__|trans|trans_choice|Lang::get)\(/g) || []).length;
        if (alguna) f.archivosEs++;
        filas.set(g, f);
    }
    return { filas, largas, lineasLargas };
}

function limpiarBlade(src) {
    return src
        .replace(/\{\{--[\s\S]*?--\}\}/g, (m) => m.replace(/[^\n]/g, ' '))
        .replace(/<script\b[\s\S]*?<\/script>/gi, (m) => m.replace(/[^\n]/g, ' '))
        .replace(/<style\b[\s\S]*?<\/style>/gi, (m) => m.replace(/[^\n]/g, ' '))
        .replace(/@php\b[\s\S]*?@endphp/g, (m) => m.replace(/[^\n]/g, ' '))
        .replace(/<\?php[\s\S]*?\?>/g, (m) => m.replace(/[^\n]/g, ' '));
}

function medirBlade(raiz) {
    const filas = new Map();
    for (const abs of listar(path.join(raiz, 'resources', 'views'), /\.blade\.php$/)) {
        const rel = path.relative(raiz, abs).split(path.sep).join('/');
        const s = rel.split('/');
        const g = s.length > 3 ? `views/${s[2]}` : 'views (raíz)';
        const src = fs.readFileSync(abs, 'utf8');
        const f = filas.get(g) || { archivos: 0, archivosEs: 0, textos: 0, atributos: 0, enEcos: 0, usaTraduccion: 0 };
        f.archivos++;
        let alguna = false;
        // cadenas con acento dentro de {{ }} y {!! !!}
        for (const m of src.matchAll(/\{\{(?!--)([\s\S]*?)\}\}|\{!!([\s\S]*?)!!\}/g)) {
            const exp = m[1] ?? m[2];
            for (const q of exp.matchAll(/'([^'\\]*(?:\\.[^'\\]*)*)'|"([^"\\]*(?:\\.[^"\\]*)*)"/g)) {
                if (esEspanol(q[1] ?? q[2] ?? '')) { f.enEcos++; alguna = true; }
            }
        }
        if (/(__|trans|trans_choice)\(|@lang\(|@choice\(/.test(src)) f.usaTraduccion++;
        const limpio = limpiarBlade(src)
            .replace(/\{\{[\s\S]*?\}\}|\{!![\s\S]*?!!\}/g, ' ')
            .replace(/@[a-zA-Z]+(\s*\((?:[^()]|\([^()]*\))*\))?/g, ' ');
        for (const m of limpio.matchAll(/<[a-zA-Z][^>]*>/g)) {
            for (const a of m[0].matchAll(/\s(title|alt|placeholder|aria-label)\s*=\s*"([^"]*)"/g)) {
                if (esEspanol(a[2])) { f.atributos++; alguna = true; }
            }
        }
        const soloTexto = limpio.replace(/<!--[\s\S]*?-->/g, ' ').split(/<[^>]*>/g);
        for (const trozo of soloTexto) {
            const t = trozo.replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim();
            if (t && /[A-Za-zÀ-ÿ]{2}/.test(t) && (MARCA.test(t) || /^[A-ZÁÉÍÓÚÑ¿¡]/.test(t) || FUNCIONALES.test(t))) {
                if (/^[a-z0-9_.\-]+$/.test(t)) continue;
                f.textos++;
                alguna = true;
            }
        }
        if (alguna) f.archivosEs++;
        filas.set(g, f);
    }
    return filas;
}

function medirLang(raiz) {
    const filas = [];
    for (const abs of listar(path.join(raiz, 'lang'), /\.(json|php)$/)) {
        const rel = path.relative(raiz, abs).split(path.sep).join('/');
        const src = fs.readFileSync(abs, 'utf8');
        if (abs.endsWith('.json')) {
            let k = 0;
            try { k = Object.keys(JSON.parse(src)).length; } catch { k = -1; }
            filas.push([rel, `${k} llaves`]);
        } else {
            const c = cadenasPhp(src).filter((x) => /[A-Za-zÀ-ÿ]/.test(x.s) && /\s/.test(x.s)).length;
            filas.push([rel, `${c} cadenas con espacio (mensajes)`]);
        }
    }
    return filas;
}

function t(cab, filas) {
    return [`| ${cab.join(' | ')} |`, `|${cab.map((_, i) => (i === 0 ? '---' : '---:')).join('|')}|`, ...filas.map((f) => `| ${f.join(' | ')} |`)].join('\n');
}

export function medirServidor(raiz) {
    const L = [];
    L.push('Patrón: lector de cadenas PHP (\'…\' y "…", sin comentarios) en `servidor.mjs`; una cadena cuenta si tiene acento, ñ, ¿ o ¡, ' +
        'o si tiene dos o más palabras, empieza con mayúscula y lleva una palabra funcional del español. En Blade se cuentan los trozos de ' +
        'texto entre etiquetas (sin `{{ }}`, directivas, `<script>` ni `<style>`) que empiezan con mayúscula o llevan acento o palabra funcional, ' +
        'los atributos `title`/`alt`/`placeholder`/`aria-label` y las cadenas con español dentro de `{{ }}`. Es una cota aproximada: ' +
        'no distingue texto que ve el usuario de texto que solo va a registros o a la IA.');
    L.push('');
    const app = medirPhp(raiz, 'app', grupoApp);
    const filasApp = [...app.filas].sort((a, b) => b[1].cadenas - a[1].cadenas || (a[0] < b[0] ? -1 : 1));
    const totApp = filasApp.reduce((s, [, f]) => ({ a: s.a + f.archivos, e: s.e + f.archivosEs, c: s.c + f.cadenas, tr: s.tr + f.traducidas }), { a: 0, e: 0, c: 0, tr: 0 });
    L.push('**`app/` (PHP)**');
    L.push('');
    L.push(t(['Carpeta', 'Archivos', 'Con español', 'Cadenas en español', 'Llamadas a __()/trans()'],
        [...filasApp.filter(([, f]) => f.cadenas > 0 || f.traducidas > 0).map(([g, f]) => [`\`${g}\``, String(f.archivos), String(f.archivosEs), String(f.cadenas), String(f.traducidas)]),
            ['**Total**', String(totApp.a), String(totApp.e), String(totApp.c), String(totApp.tr)]]));
    L.push('');
    L.push(`Cadenas en español de más de 300 caracteres en \`app/\` (casi todas instrucciones para la IA o plantillas), contadas aparte: ${app.largas} (${app.lineasLargas} renglones).`);
    L.push('');
    const vistas = medirBlade(raiz);
    const fv = [...vistas].sort((a, b) => (b[1].textos + b[1].atributos + b[1].enEcos) - (a[1].textos + a[1].atributos + a[1].enEcos) || (a[0] < b[0] ? -1 : 1));
    const tv = fv.reduce((s, [, f]) => ({ a: s.a + f.archivos, e: s.e + f.archivosEs, x: s.x + f.textos, at: s.at + f.atributos, ec: s.ec + f.enEcos, u: s.u + f.usaTraduccion }), { a: 0, e: 0, x: 0, at: 0, ec: 0, u: 0 });
    L.push('**`resources/views/` (Blade, incluye los PDF)**');
    L.push('');
    L.push(t(['Carpeta', 'Archivos', 'Con español', 'Trozos de texto', 'Atributos', 'Cadenas en {{ }}', 'Archivos con __()/@lang'],
        [...fv.map(([g, f]) => [`\`${g}\``, String(f.archivos), String(f.archivosEs), String(f.textos), String(f.atributos), String(f.enEcos), String(f.usaTraduccion)]),
            ['**Total**', String(tv.a), String(tv.e), String(tv.x), String(tv.at), String(tv.ec), String(tv.u)]]));
    L.push('');
    L.push('**`lang/`**');
    L.push('');
    L.push(t(['Archivo', 'Contenido'], medirLang(raiz).map(([a, b]) => [`\`${a}\``, b])));
    L.push('');
    L.push('**Fuentes de catálogos que no están en `resources/js` (texto que llega como dato)**');
    L.push('');
    const filasCat = [];
    for (const [carpeta, nombre] of [['config', 'config/'], [path.join('database', 'seeders'), 'database/seeders/'], [path.join('database', 'migrations'), 'database/migrations/']]) {
        const m = medirPhp(raiz, carpeta, () => nombre);
        const f = m.filas.get(nombre);
        if (f) filasCat.push([`\`${nombre}\` (PHP)`, String(f.archivos), String(f.archivosEs), String(f.cadenas + m.largas)]);
    }
    const datos = [...listar(path.join(raiz, 'database', 'data'), /\.(json|csv|txt|xlsx)$/), ...listar(path.join(raiz, 'database', 'seeders'), /\.(json|csv|txt|xlsx)$/)];
    for (const d of datos) {
        filasCat.push([`\`${path.relative(raiz, d).split(path.sep).join('/')}\``, '1', '—', `${Math.round(fs.statSync(d).size / 1024)} KB, no se cuenta por cadena`]);
    }
    // enums de PHP en cualquier carpeta de app/
    const enums = listar(path.join(raiz, 'app'), /\.php$/).filter((f) => /\/Enums\//.test(f));
    let cadEnums = 0;
    for (const f of enums) cadEnums += cadenasPhp(fs.readFileSync(f, 'utf8')).filter((x) => esEspanol(x.s)).length;
    filasCat.push(['enums de PHP (`app/**/Enums/`)', String(enums.length), '—', String(cadEnums)]);
    L.push(t(['Fuente', 'Archivos', 'Con español', 'Cadenas en español'], filasCat));
    return L.join('\n');
}
