// La lista de pacientes y la barra superior prometen lo mismo, y solo lo que hacen las dos (comprobado el 28-nov-2026 en
// el servidor local con datos ficticios): la búsqueda rápida de la barra encuentra por nombre, teléfono y CURP, pero no
// por fecha de nacimiento; la lista completa (Enter) encuentra eso y además la fecha de nacimiento.
// Correr con: node --test tests/js/textosBusqueda.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const leer = (ruta) => readFileSync(new URL(`../../${ruta}`, import.meta.url), 'utf8')

test('el subtítulo de la lista y la barra dicen «nombre, teléfono o CURP»', () => {
    const lista = leer('resources/js/Pages/V2/Patients/Index.vue')
    const barra = leer('resources/js/Components/V2/Layout/BusquedaPacientes.vue')
    assert.match(lista, /Busca por nombre, teléfono o CURP desde la barra de arriba\./)
    assert.match(barra, /tr\('Buscar paciente por nombre, teléfono o CURP'\)/)
    assert.doesNotMatch(lista, /fecha de nacimiento desde la barra/)
})
