// «Para un usuario en español nada cambia»: cada plantilla .vue de resources/js se compila sin la transformación de
// textos y con ella, y las dos se pintan en español con exactamente las mismas entradas (tools/i18n/arnes.mjs).
// La salida tiene que ser idéntica, byte por byte, en todas.
//   - Con TODAS las frases del catálogo como si estuvieran traducidas (la prueba más dura: se envuelve todo lo que la
//     transformación sabe envolver).
//   - Con los diccionarios reales (lo que se despliega).
// Correr con: node --test tests/js/i18nEquivalencia.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import fs from 'node:fs'
import { archivosVue, compilar, pintar, relativa } from '../../tools/i18n/arnes.mjs'
import { __exT, __reiniciar } from '../../resources/js/i18n/interfaz/index.js'
import { leerDiccionarios, llavesPorArea, crearLlavesDe, conjuntoDeLlaves } from '../../resources/js/i18n/interfaz/compilar/diccionarios.js'
import { areaDe, archivoDeArea } from '../../resources/js/i18n/interfaz/compilar/reglas.js'
import { extraerTextos } from '../../tools/i18n/extraer.mjs'

const ARCHIVOS = archivosVue()

async function comparar(llavesDe) {
    __reiniciar() // español
    const r = { plantillas: 0, iguales: 0, distintas: [], conErrorEnAmbas: [], envueltos: { a: 0, b: 0, c: 0 }, cambiadas: new Set() }
    for (const abs of ARCHIVOS) {
        const antes = compilar(abs)
        if (antes === null) continue
        const despues = compilar(abs, { llavesDe, alAplicar: (_l, tipo, archivo) => { r.envueltos[tipo]++; r.cambiadas.add(archivo) } })
        r.plantillas++
        const a = await pintar(antes, { exT: __exT })
        const b = await pintar(despues, { exT: __exT })
        if (a === b) r.iguales++
        else r.distintas.push(relativa(abs))
        if (a.startsWith('ERROR')) r.conErrorEnAmbas.push(relativa(abs))
    }
    return r
}

test('con todas las frases del catálogo envueltas, español idéntico en todas las plantillas', async (t) => {
    const { finales } = await extraerTextos()
    // Todas las frases, y cada frase pedida con contexto también en ese contexto (para que se envuelva con __exTEn).
    const todas = conjuntoDeLlaves()
    for (const e of finales) {
        todas.add(e.texto)
        if (e.ctx) {
            if (!todas.contextos.has(e.ctx)) todas.contextos.set(e.ctx, new Set())
            todas.contextos.get(e.ctx).add(e.texto)
        }
    }
    const r = await comparar(() => todas)
    t.diagnostic(`plantillas: ${r.plantillas}; idénticas: ${r.iguales}; envueltos a/b/c: ${r.envueltos.a}/${r.envueltos.b}/${r.envueltos.c}`)
    t.diagnostic(`plantillas que el arnés no termina de pintar (mismo error con y sin la transformación): ${r.conErrorEnAmbas.length}`)
    assert.equal(r.plantillas, ARCHIVOS.length, 'todas las plantillas compilan')
    assert.deepEqual(r.distintas, [])
    assert.ok(r.envueltos.a + r.envueltos.b + r.envueltos.c > 4000, 'la prueba de verdad envolvió textos')
    // El arnés pinta todas (antes desbordaba la pila en las 10 que usan v-html) y las dos ramas
    // de cada condición de las expresiones.
    assert.deepEqual(r.conErrorEnAmbas, [], 'todas se pintan completas')
})

test('con los diccionarios reales, español idéntico y solo cambian los archivos con textos traducidos', async (t) => {
    const { porIdioma } = await leerDiccionarios()
    const llavesDe = crearLlavesDe(llavesPorArea(porIdioma), { areaDeArchivo: (rel) => archivoDeArea(areaDe(rel)) })
    const r = await comparar(llavesDe)
    t.diagnostic(`plantillas: ${r.plantillas}; con textos envueltos: ${r.cambiadas.size}; envueltos a/b/c: ${r.envueltos.a}/${r.envueltos.b}/${r.envueltos.c}`)
    assert.deepEqual(r.distintas, [])
    // Una plantilla sin textos traducidos compila exactamente igual que antes (salvo que lleve v-contexto: la directiva
    // se quita siempre; su español se compara arriba).
    for (const abs of ARCHIVOS) {
        if (r.cambiadas.has(relativa(abs)) || fs.readFileSync(abs, 'utf8').includes('v-contexto:')) continue
        assert.equal(compilar(abs, { llavesDe }), compilar(abs), `${relativa(abs)} cambió sin textos traducidos`)
    }
})
