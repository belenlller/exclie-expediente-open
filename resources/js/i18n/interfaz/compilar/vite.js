// Complemento de Vite del idioma de la interfaz. Uso en vite.config.js:
//
//   const textos = textosInterfaz();
//   vue({ template: { compilerOptions: { nodeTransforms: [textos.transformarPlantilla] } } }),
//   textos.plugin,
//
// Hace tres cosas:
//   1. Al empezar a compilar lee los diccionarios (compilar/diccionarios.js) y le pasa sus llaves a la transformación de
//      plantillas (compilar/plantilla.js), que en cada archivo solo toca los textos traducidos en el diccionario de su
//      área o en «comun».
//   2. En cada módulo de resources/js ya compilado: cambia `_ctx.__exT` y `_ctx.__exTEn` por las funciones importadas
//      del módulo de ejecución y, si el área del archivo tiene diccionario, agrega `__exArea('<área>')` para que en otro
//      idioma se baje ese diccionario antes de pintar la pantalla.
//   3. Detiene la compilación si queda algún `.__exT` o `.__exTEn` (sería una pantalla rota para todos los usuarios) o
//      una directiva v-contexto sin quitar (un archivo que la transformación no toca, como los de EXCLUIDOS).
// Los archivos de EXCLUIDOS (reglas.js) y los de resources/js/i18n no se tocan.
import path from 'node:path';
import { MagicString } from 'vue/compiler-sfc';
import { crearTransformador } from './plantilla.js';
import { DIR_DICCIONARIOS, leerDiccionarios, llavesPorArea, crearLlavesDe, areasConDiccionario } from './diccionarios.js';
import { areaDe, archivoDeArea, EXCLUIDOS } from './reglas.js';

const RUNTIME = '@/i18n/interfaz/index.js';
const RESTO_DE_CTX = /\b_ctx\.(__exTEn|__exT)\b/g;
const CONTEXTO_SIN_QUITAR = /resolveDirective\(\s*["']contexto["']\s*\)/;

function fallar(contexto, mensaje) {
    if (typeof contexto?.error === 'function') contexto.error(mensaje);
    throw new Error(mensaje);
}

export function textosInterfaz({ raiz = process.cwd() } = {}) {
    let llavesDe = () => new Set();
    let areas = new Set();
    let raizActual = raiz;

    const relativa = (abs) => {
        if (!abs) return '';
        const limpio = abs.split('?')[0];
        return path.relative(raizActual, limpio).split(path.sep).join('/');
    };

    async function cargar(fresco = false) {
        const { porIdioma } = await leerDiccionarios({ fresco });
        llavesDe = crearLlavesDe(llavesPorArea(porIdioma), { areaDeArchivo: (rel) => archivoDeArea(areaDe(rel)) });
        areas = areasConDiccionario(porIdioma);
    }

    const transformarPlantilla = crearTransformador({ llavesDe: (rel) => llavesDe(rel), relativa });

    const plugin = {
        name: 'exclie:textos-interfaz',
        configResolved(config) {
            raizActual = config.root;
        },
        async buildStart() {
            await cargar();
        },
        configureServer(server) {
            server.watcher.add(DIR_DICCIONARIOS);
            server.watcher.on('all', async (_evento, archivo) => {
                if (!archivo.startsWith(DIR_DICCIONARIOS)) return;
                await cargar(true);
                server.moduleGraph.invalidateAll();
                server.ws.send({ type: 'full-reload' });
            });
        },
        transform(code, id) {
            const rel = relativa(id);
            if (!/^resources\/js\/.+\.(vue|js|ts)$/.test(rel)) return null;
            if (CONTEXTO_SIN_QUITAR.test(code)) {
                fallar(this, `textos de la interfaz: ${rel} usa v-contexto en un archivo que la transformación no toca (EXCLUIDOS o fuera de resources/js)`);
            }
            if (rel.startsWith('resources/js/i18n/') || EXCLUIDOS.has(rel)) return null;
            const consulta = id.includes('?') ? id.slice(id.indexOf('?')) : '';
            // En los .vue: el módulo principal y los bloques de script o plantilla (con <script setup lang="ts"> el
            // script, con la plantilla adentro, va en `?vue&type=script…`); estilos y demás bloques no.
            if (consulta && !/[?&]type=(template|script)\b/.test(consulta)) return null;
            const usados = new Set([...code.matchAll(RESTO_DE_CTX)].map((m) => m[1]));
            const area = archivoDeArea(areaDe(rel));
            const registra = !consulta && areas.has(area);
            if (!usados.size && !registra) return null;
            const s = new MagicString(code);
            if (usados.size) s.replace(RESTO_DE_CTX, (_m, nombre) => nombre);
            const nombres = [
                usados.has('__exT') ? '__exT' : null,
                usados.has('__exTEn') ? '__exTEn' : null,
                registra ? '__exArea' : null,
            ].filter(Boolean);
            s.prepend(`import { ${nombres.join(', ')} } from ${JSON.stringify(RUNTIME)};${registra ? `__exArea(${JSON.stringify(area)});` : ''}\n`);
            return { code: s.toString(), map: s.generateMap({ hires: 'boundary', source: id }) };
        },
        renderChunk(code, chunk) {
            // Corre antes de minificar; aun así se busca cualquier acceso «.__exT» o «.__exTEn», con o sin `_ctx`.
            const m = /\.__exT(En)?\b/.exec(code);
            if (m) {
                const cerca = code.slice(Math.max(0, m.index - 120), m.index + 40).replace(/\s+/g, ' ');
                this.error(`textos de la interfaz: quedó un «${m[0]}» sin reemplazar en ${chunk.fileName}: …${cerca}…`);
            }
            if (CONTEXTO_SIN_QUITAR.test(code)) {
                this.error(`textos de la interfaz: quedó una directiva v-contexto sin quitar en ${chunk.fileName}`);
            }
            return null;
        },
    };

    return { plugin, transformarPlantilla, cargar };
}
