<script setup>
/**
 * Resumen clínico del expediente: última toma de signos, diagnósticos recientes, medicamentos
 * actuales y acceso a los antecedentes. Lo arma PatientRecordOverviewService con las consultas que
 * el médico puede ver. El rojo solo aparece en un signo fuera de rango.
 */
import { computed } from 'vue'
import { fechaLegible } from './fechas'
import { MODOS, SEGUNDOS } from './useResumenPlegable'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
    summary: { type: Object, default: () => ({}) },
    modo: { type: String, default: 'avanza' },
    fijado: { type: Boolean, default: false },
    conReloj: { type: Boolean, default: false },
    resta: { type: Number, default: SEGUNDOS },
    // En la hoja del teléfono no hay ancho que ceder: sin modo ni «Fijar».
    enHoja: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modo', 'update:fijado', 'antecedentes', 'cerrar'])

const signos = computed(() => props.summary?.last_vitals || null)
const diagnosticos = computed(() => props.summary?.diagnoses || [])
const medicamentos = computed(() => props.summary?.medications || null)
const vacio = computed(() => !signos.value && !diagnosticos.value.length && !medicamentos.value)

const CIRCUNFERENCIA = 2 * Math.PI * 11
const avanceAro = computed(() => CIRCUNFERENCIA * (1 - props.resta / SEGUNDOS))

function desde(dx) {
    if (!dx.since) return null
    return dx.since === dx.last ? `${fechaLegible(dx.since, { corto: true })}` : tr`desde ${fechaLegible(dx.since, { corto: true })}`
}
</script>

<template>
    <section class="resumen" aria-labelledby="resumen-titulo">
        <header class="resumen__cab">
            <h2 id="resumen-titulo" class="resumen__titulo">Resumen clínico</h2>
            <span
                v-if="conReloj && !enHoja"
                class="aro"
                :title="`Se guarda en ${resta} s; se detiene mientras lo lees`"
                role="timer"
                :aria-label="`Se guarda en ${resta} segundos`"
            >
                <svg viewBox="0 0 26 26" aria-hidden="true">
                    <circle class="aro__fondo" cx="13" cy="13" r="11" />
                    <circle class="aro__valor" cx="13" cy="13" r="11" :stroke-dasharray="CIRCUNFERENCIA" :stroke-dashoffset="avanceAro" />
                </svg>
                <span class="num">{{ resta }}</span>
            </span>
            <v-btn v-if="enHoja" icon="mdi-close" variant="text" size="small" aria-label="Cerrar el resumen" @click="emit('cerrar')" />
            <template v-if="!enHoja">
                <v-menu location="bottom end">
                    <template #activator="{ props: menuProps }">
                        <v-btn v-bind="menuProps" icon="mdi-tune-variant" variant="text" size="small" aria-label="Cuándo se guarda el resumen" />
                    </template>
                    <v-list density="compact" nav>
                        <v-list-subheader>El resumen…</v-list-subheader>
                        <v-list-item
                            v-for="m in MODOS"
                            :key="m.value"
                            :title="tr(m.title)"
                            :active="modo === m.value"
                            color="primary"
                            @click="emit('update:modo', m.value)"
                        />
                    </v-list>
                </v-menu>
                <button type="button" class="fijar" :aria-pressed="fijado" @click="emit('update:fijado', !fijado)">
                    {{ fijado ? 'Fijado' : 'Fijar' }}
                </button>
            </template>
        </header>

        <div class="resumen__bloque">
            <template v-if="signos">
                <h3>Última toma · {{ fechaLegible(signos.date, { corto: true }) }}</h3>
                <div class="signos">
                    <div v-for="s in signos.items" :key="s.key" class="signo" :class="{ 'signo--fuera': s.status === 'fuera' }">
                        <b class="num">{{ s.value }}<small v-if="s.unit && s.key !== 'bp'"> {{ s.unit }}</small></b>
                        <span>{{ tr(s.label) }}<template v-if="s.status === 'fuera'"> · fuera de rango</template><template v-else-if="s.status === 'vigilar'"> · vigilar</template></span>
                    </div>
                </div>
            </template>

            <template v-if="diagnosticos.length">
                <h3>Diagnósticos activos</h3>
                <ul class="resumen__dx">
                    <li v-for="dx in diagnosticos" :key="dx.label" :title="dx.code ? `${dx.code} ${dx.label}` : dx.label">
                        {{ dx.label }} <small v-if="desde(dx)">· {{ desde(dx) }}</small>
                    </li>
                </ul>
            </template>

            <template v-if="medicamentos">
                <h3>Medicamentos actuales · receta del {{ fechaLegible(medicamentos.date, { corto: true }) }}</h3>
                <ul>
                    <li v-for="(m, i) in medicamentos.items" :key="i">
                        {{ m.medication }}<small v-if="m.detail"> · {{ m.detail }}</small>
                    </li>
                </ul>
            </template>

            <p v-if="vacio" class="resumen__vacio">
                Aún no hay signos, diagnósticos ni recetas. Se llenan solos con la primera consulta.
            </p>

            <v-btn variant="text" color="primary" class="text-none px-0" @click="emit('antecedentes')">
                Ver antecedentes completos<template v-if="summary?.antecedents_count"> ({{ summary.antecedents_count }})</template>
            </v-btn>
        </div>
    </section>
</template>

<style scoped>
.resumen { --linea: rgb(var(--v-theme-outline-variant)); --suave: rgba(var(--v-theme-on-surface), 0.66); }
.resumen__cab { display: flex; align-items: center; gap: 6px; margin-bottom: 12px; min-height: 36px; }
.resumen__titulo { flex: 1; margin: 0; font-size: 13px; font-weight: 600; letter-spacing: 0.06em; text-transform: uppercase; color: rgba(var(--v-theme-on-surface), 0.5); }
.resumen__bloque { border: 1px solid var(--linea); border-radius: 16px; padding: 18px; background: rgb(var(--v-theme-surface)); }
.resumen__bloque h3 { margin: 0 0 6px; font-size: 13px; font-weight: 600; color: var(--suave); }
.resumen__bloque ul { margin: 0 0 16px; padding: 0; list-style: none; }
.resumen__bloque li { padding: 3px 0; }
.resumen__bloque li small { color: var(--suave); }
/* La fecha de un diagnóstico («desde 1 mar 2025») no se parte a la mitad: si no cabe, baja entera. */
.resumen__dx small { white-space: nowrap; }
.resumen__vacio { color: var(--suave); margin: 0 0 8px; }
/* Tres columnas a 340 px; cuatro cuando el panel se ensancha (pantallas anchas o menú contraído). Nunca más de cuatro
   (el 22 % lo impide), también en la hoja del teléfono en horizontal. */
.signos { display: grid; grid-template-columns: repeat(auto-fill, minmax(max(90px, 22%), 1fr)); gap: 8px; margin: 0 0 16px; }
.signo { background: rgba(var(--v-theme-on-surface), 0.04); border-radius: 10px; padding: 8px 10px; min-width: 0; }
.signo b { display: block; font-size: 17px; font-weight: 650; white-space: nowrap; }
.signo b small { font-size: 12px; font-weight: 500; color: var(--suave); }
.signo span { font-size: 12px; color: var(--suave); }
.signo--fuera b, .signo--fuera span { color: rgb(var(--v-theme-error)); }
.aro { position: relative; width: 26px; height: 26px; display: grid; place-items: center; font-size: 11px; color: var(--suave); }
.aro svg { position: absolute; inset: 0; transform: rotate(-90deg); }
.aro circle { fill: none; stroke-width: 2.5; }
.aro__fondo { stroke: var(--linea); }
.aro__valor { stroke: rgb(var(--v-theme-primary)); stroke-linecap: round; transition: stroke-dashoffset 1s linear; }
.fijar { font-size: 13px; color: var(--suave); padding: 4px 10px; border-radius: 999px; border: 0; background: transparent; cursor: pointer; transition: background-color 200ms, color 200ms; }
.fijar:hover { background: rgba(var(--v-theme-on-surface), 0.06); color: rgb(var(--v-theme-on-surface)); }
.fijar[aria-pressed='true'] { background: rgb(var(--v-theme-primary-container)); color: rgb(var(--v-theme-on-primary-container)); font-weight: 600; }
.fijar:focus-visible { outline: 2px solid rgb(var(--v-theme-primary)); outline-offset: 2px; }
.num { font-variant-numeric: tabular-nums; }
.resumen :deep(.v-btn) { letter-spacing: 0; }
@media (prefers-reduced-motion: reduce) {
    .resumen * { transition: none !important; }
}
</style>
