<script setup>
import { computed } from 'vue';
import { ultimaToma, fechaCorta, detalleRenglon } from './consultaDocumento.js';

// Lo último del paciente, con lo que ya llega a la pantalla (receta e historial de diagnósticos) y con la lista
// de consultas anteriores. Se puede guardar (plegar) para dejar más espacio a la nota.
const props = defineProps({
    anteriores: { type: Array, default: () => [] },
    cargando: { type: Boolean, default: false },
    fallo: { type: Boolean, default: false },
    ultimaReceta: { type: Object, default: null },
    historicos: { type: Array, default: () => [] },
    plegable: { type: Boolean, default: true },
});
const emit = defineEmits(['plegar', 'ficha', 'anteriores', 'recetas', 'reintentar']);

const toma = computed(() => ultimaToma(props.anteriores));
const ultima = computed(() => props.anteriores[0] ?? null);
const diagnosticos = computed(() => props.historicos.slice(0, 5));
</script>

<template>
    <aside class="cd-ctx" aria-label="Resumen del paciente">
        <div class="cd-ctx__cab">
            <h2 class="cd-ctx__t">Lo último del paciente</h2>
            <button v-if="plegable" type="button" class="cd-ctx__plegar" aria-label="Guardar el resumen" title="Guardar el resumen" @click="emit('plegar')">
                <v-icon icon="mdi-chevron-right" size="18" />
            </button>
        </div>

        <div v-if="cargando" class="d-flex flex-column ga-2 mb-3">
            <v-skeleton-loader type="list-item-two-line" />
        </div>
        <p v-else-if="fallo" class="cd-ctx__nota">
            No se pudieron cargar las consultas anteriores.
            <button type="button" class="cd-ctx__enlace" @click="emit('reintentar')">Reintentar</button>
        </p>

        <template v-if="toma">
            <h3>Última toma · {{ fechaCorta(toma.fecha, { conAnio: false }) }}</h3>
            <div class="cd-ctx__signos">
                <div v-for="v in toma.valores.slice(0, 6)" :key="v.etiqueta">
                    <b class="cd-num-t">{{ v.valor }}</b><span>{{ v.etiqueta }}</span>
                </div>
            </div>
        </template>

        <template v-if="ultimaReceta">
            <h3>Medicamentos actuales</h3>
            <ul>
                <li v-for="(r, i) in ultimaReceta.renglones.slice(0, 6)" :key="i">
                    {{ r.medication }}<small v-if="detalleRenglon(r)"> · {{ detalleRenglon(r) }}</small>
                </li>
            </ul>
            <p class="cd-ctx__nota">Según la receta del {{ fechaCorta(ultimaReceta.fecha) }}.</p>
        </template>

        <template v-if="ultima">
            <h3>Última consulta · {{ fechaCorta(ultima.consulted_at, { conAnio: false }) }}</h3>
            <p class="cd-ctx__texto">{{ ultima.reason || 'Sin motivo escrito' }}<small v-if="ultima.doctor"> · {{ ultima.doctor }}</small></p>
        </template>

        <template v-if="diagnosticos.length">
            <h3>Diagnósticos previos</h3>
            <ul>
                <li v-for="(d, i) in diagnosticos" :key="i">
                    {{ d.name ?? d.description }}<small v-if="d.date ?? d.consulted_at"> · {{ fechaCorta(d.date ?? d.consulted_at) }}</small>
                </li>
            </ul>
            <p v-if="historicos.length > 5" class="cd-ctx__nota">y {{ historicos.length - 5 }} más</p>
        </template>

        <p v-if="!cargando && !fallo && !toma && !ultimaReceta && !ultima && !diagnosticos.length" class="cd-ctx__nota">
            Es la primera consulta registrada de este paciente.
        </p>

        <div class="cd-ctx__acc">
            <button type="button" class="cd-ctx__enlace" @click="emit('ficha')">Ficha y antecedentes</button>
            <button type="button" class="cd-ctx__enlace" @click="emit('anteriores')">Consultas anteriores</button>
            <button type="button" class="cd-ctx__enlace" @click="emit('recetas')">Histórico de recetas</button>
        </div>
    </aside>
</template>

<style scoped>
.cd-ctx { padding: 18px; border: 1px solid var(--cd-linea); border-radius: 16px; background: var(--cd-fondo); }
.cd-ctx__cab { display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; }
.cd-ctx__t { margin: 0; font-size: 13px; font-weight: 600; color: var(--cd-tinta); }
.cd-ctx__plegar { display: grid; place-items: center; width: 28px; height: 28px; border-radius: 999px; color: var(--cd-suave); }
.cd-ctx__plegar:hover { background: var(--cd-campo); color: var(--cd-tinta); }
.cd-ctx__plegar:focus-visible { outline: 2px solid var(--cd-acento); outline-offset: 2px; }
.cd-ctx h3 { margin: 14px 0 6px; font-size: 13px; font-weight: 600; color: var(--cd-suave); }
.cd-ctx ul { margin: 0; padding: 0; list-style: none; }
.cd-ctx li { padding: 3px 0; font-size: 14.5px; color: var(--cd-tinta); }
.cd-ctx small { color: var(--cd-suave); font-size: 12.5px; }
.cd-ctx__signos { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
.cd-ctx__signos div { background: var(--cd-campo); border-radius: 10px; padding: 8px 10px; min-width: 0; }
.cd-ctx__signos b { display: block; font-size: 16px; font-weight: 650; color: var(--cd-tinta); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cd-ctx__signos span { font-size: 12px; color: var(--cd-suave); }
.cd-ctx__texto { margin: 0; font-size: 14.5px; color: var(--cd-tinta); }
.cd-ctx__nota { margin: 4px 0 0; font-size: 12.5px; color: var(--cd-suave); }
.cd-ctx__acc { display: flex; flex-direction: column; align-items: flex-start; gap: 2px; margin-top: 16px; }
.cd-ctx__enlace { padding: 4px 0; color: var(--cd-acento-fuerte); font-weight: 600; font-size: 14px; }
.cd-ctx__enlace:hover { text-decoration: underline; }
.cd-ctx__enlace:focus-visible { outline: 2px solid var(--cd-acento); outline-offset: 2px; border-radius: 4px; }
.cd-num-t { font-variant-numeric: tabular-nums; }
</style>
