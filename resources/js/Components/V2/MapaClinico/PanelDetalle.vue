<script setup>
/**
 * Panel del mapa clínico: «qué cambió en esta visita», o el detalle de un diagnóstico, un tratamiento, un estudio o
 * un renglón de seguimiento. A la derecha en escritorio y debajo en teléfono (lo acomoda ClinicalGraph).
 * Conserva las acciones del mapa de antes: abrir la consulta, descargar un resultado, resumen con IA y ver bioseñal.
 * Todo texto va por interpolación de Vue: nada de HTML con datos de usuarios.
 */
import { computed, ref, watch } from 'vue'
import { dia, fechaCorta, fechaLarga } from './escala.js'
import { CARRILES_ESTUDIO, SIGNOS, cambiosDeVisita, relacionesDe, textoTramo, textoFirmeza, num } from './datos.js'
import { useLocale } from '@/composables/useLocale'

const { tr, trEn } = useLocale()

const props = defineProps({
    seleccion: { type: Object, default: null },
    idx: { type: Object, required: true },
    nodoPorId: { type: Object, required: true }, // Map id → nodo de graph-data (payload de antes)
    biosignalStudies: { type: Array, default: () => [] },
    puedeResumen: { type: Boolean, default: false },
    puedeBiosenal: { type: Boolean, default: false },
})
const emit = defineEmits(['elegir', 'abrir-consulta', 'descargar', 'resumen', 'ver-biosenal'])

const anio = computed(() => (dia(props.idx.mapa?.today) ? new Date(dia(props.idx.mapa.today)).getFullYear() : null))
const corta = (iso) => fechaCorta(dia(iso), anio.value)
const total = computed(() => props.idx.visitas.length)

const visita = computed(() => (props.seleccion?.tipo === 'visita' ? props.idx.visitaPorId.get(props.seleccion.id) : null))
const cambios = computed(() => cambiosDeVisita(visita.value, props.idx))
const dx = computed(() => (props.seleccion?.tipo === 'dx' ? props.idx.dx.get(props.seleccion.key) : null))
const tx = computed(() => (props.seleccion?.tipo === 'tx' ? props.idx.tx.get(props.seleccion.key) : null))
const relaciones = computed(() => (dx.value || tx.value ? relacionesDe((dx.value || tx.value).key, props.idx) : []))

const estudio = computed(() => (props.seleccion?.tipo === 'estudio' ? props.idx.estudios.get(props.seleccion.ref) : null))
const evento = computed(() => (estudio.value ? props.nodoPorId.get(estudio.value.ref)?.value || null : null))
const tipoEstudio = computed(() => ({ result: tr('Resultado'), biosignal: tr('Bioseñal'), radiology: tr('Imagen') }[estudio.value?.type] || tr('Estudio')))
const estadoBiosenal = computed(() => {
    const st = evento.value?.raw?.status
    return st === 'processing' ? tr('Procesando') : st === 'pending' ? tr('Pendiente') : st === 'failed' ? tr('No se pudo leer') : st
})

const seg = computed(() => {
    if (props.seleccion?.tipo !== 'seg') return null
    const carril = CARRILES_ESTUDIO.find((c) => c.key === props.seleccion.key)
    if (carril) {
        const lista = [...props.idx.estudios.values()].filter((s) => s.lane === carril.lane).reverse()
        return { nombre: tr(carril.nombre), estudios: lista, fuera: lista.filter((s) => s.out_of_range).length, relaciones: relacionesDe(carril.key, props.idx) }
    }
    const signo = SIGNOS.find((c) => c.key === props.seleccion.key)
    if (signo) {
        const serie = [...(props.idx.mapa?.vitals?.[signo.serie] || [])].reverse()
        return {
            nombre: tr(signo.nombre),
            signo,
            puntos: serie.slice(0, 12).map((p) => ({
                fecha: p.date,
                valor: signo.serie === 'bp' ? `${num(p.value)}/${num(p.value2)}` : num(p.value),
                fuente: p.source === 'antropometria' ? tr('antropometría') : trEn('fuente')('consulta'),
            })),
            total: serie.length,
        }
    }
    return null
})

// La lista de estudios de un renglón empieza con los 10 más recientes y se puede abrir completa (en el modo Mapa es la
// única forma de llegar a los más viejos).
const verTodos = ref(false)
watch(() => props.seleccion, () => { verTodos.value = false })
const LIMITE_ESTUDIOS = 10

function visitaDe(fecha) {
    return props.idx.visitas.find((v) => v.date === fecha) || null
}
function irAVisita(id) {
    if (id !== null && id !== undefined) emit('elegir', { tipo: 'visita', id })
}
function anterior() {
    const i = visita.value?.indice ?? total.value
    if (i > 0) irAVisita(props.idx.visitas[i - 1].id)
}
function siguiente() {
    const i = visita.value?.indice ?? -1
    if (i < total.value - 1) irAVisita(props.idx.visitas[i + 1].id)
}
function textoReceta(p) {
    return [corta(p.date), p.dosage, p.frequency, p.duration].filter(Boolean).join(' · ')
}
function textoFuera(s) {
    if (!s?.out_of_range) return ''
    const unidad = s.unit ? ` ${s.unit}` : ''
    return `Valor ${num(s.value)}${unidad}, referencia ${s.reference_range}: ${s.out_of_range}`
}
function verBiosenal() {
    const raw = evento.value?.raw
    if (!raw) return
    const study = props.biosignalStudies.find((s) => s.id === raw.id)
    if (study) emit('ver-biosenal', study)
}
</script>

<template>
    <div class="mcp">
        <!-- Visita: qué cambió -->
        <section v-if="visita" class="mcp-caja" aria-label="Detalle de la visita">
            <p class="mcp-sub">Visita {{ visita.indice + 1 }} de {{ total }} · {{ fechaLarga(visita.date) }}<template v-if="visita.time"> · {{ visita.time }}</template></p>
            <h3 class="mcp-titulo">{{ visita.title || (visita.first_time ? 'Consulta de primera vez' : 'Consulta subsecuente') }}</h3>
            <p v-if="visita.doctor" class="mcp-meta">Dr(a). {{ visita.doctor }}</p>
            <p v-if="visita.reason" class="mcp-motivo">{{ visita.reason }}</p>

            <h4 class="mcp-h">Qué cambió en esta visita</h4>
            <ul class="mcp-lista">
                <li v-for="(c, i) in cambios" :key="i" :class="{ 'mcp-aviso': c.aviso, 'mcp-nota': c.nota }">
                    <button v-if="c.ref" type="button" class="mcp-enlace mcp-enlace--fila" :class="{ 'mcp-aviso': c.aviso }" @click="emit('elegir', { tipo: 'estudio', ref: c.ref })">{{ c.texto }}</button>
                    <template v-else>{{ c.texto }}</template>
                </li>
            </ul>

            <template v-if="visita.diagnoses.length">
                <h4 class="mcp-h">Diagnósticos anotados</h4>
                <div class="mcp-enlaces">
                    <button v-for="k in visita.diagnoses" :key="k" type="button" class="mcp-enlace" :class="{ 'mcp-enlace--principal': k === visita.primary_diagnosis }" @click="emit('elegir', { tipo: 'dx', key: k })">
                        {{ idx.dx.get(k)?.label || k }}<span v-if="k === visita.primary_diagnosis" class="mcp-principal"> · principal</span>
                    </button>
                </div>
            </template>

            <template v-if="visita.surgical_note">
                <h4 class="mcp-h">Nota quirúrgica</h4>
                <p v-if="visita.surgical_note.procedure" class="mcp-motivo">{{ visita.surgical_note.procedure }}</p>
                <p v-if="visita.surgical_note.diagnosis" class="mcp-meta">Diagnóstico: {{ visita.surgical_note.diagnosis }}</p>
            </template>

            <div class="mcp-acciones">
                <v-btn class="text-none" variant="tonal" rounded="pill" size="small" :disabled="visita.indice === 0" @click="anterior">Anterior</v-btn>
                <v-btn class="text-none" variant="tonal" rounded="pill" size="small" :disabled="visita.indice === total - 1" @click="siguiente">Siguiente</v-btn>
                <v-btn class="text-none" color="primary" variant="flat" rounded="pill" size="small" prepend-icon="mdi-eye" @click="emit('abrir-consulta', visita.id)">Abrir la consulta</v-btn>
            </div>
        </section>

        <!-- Diagnóstico -->
        <section v-else-if="dx" class="mcp-caja" aria-label="Detalle del diagnóstico">
            <p class="mcp-sub">Diagnóstico<template v-if="dx.code"> · {{ dx.code }}</template></p>
            <h3 class="mcp-titulo">{{ dx.label }}</h3>
            <p class="mcp-meta">
                <template v-if="dx.visits.length === 1">Anotado una vez, el {{ fechaLarga(dx.start) }}</template>
                <template v-else>Anotado en {{ dx.visits.length }} consultas, del {{ fechaLarga(dx.start) }} al {{ fechaLarga(dx.end) }}</template>
            </p>
            <p v-if="dx.primary_visits?.length" class="mcp-meta">Anotado como diagnóstico principal en {{ dx.primary_visits.length }} de {{ dx.visits.length }} {{ dx.visits.length === 1 ? 'consulta' : 'consultas' }}</p>
            <p class="mcp-deducido">La barra va de la primera a la última consulta en que se anotó. El sistema no registra cuándo empezó ni si se resolvió.</p>
            <template v-if="dx.variants.length > 1">
                <h4 class="mcp-h">También se escribió como</h4>
                <ul class="mcp-lista mcp-lista--suave"><li v-for="v in dx.variants.filter((t) => t !== dx.label)" :key="v">{{ v }}</li></ul>
            </template>
            <template v-if="relaciones.length">
                <h4 class="mcp-h">Relacionado (deducido de las consultas)</h4>
                <ul class="mcp-lista">
                    <li v-for="r in relaciones" :key="r.key">
                        <button type="button" class="mcp-enlace" @click="emit('elegir', r.key.startsWith('tx:') ? { tipo: 'tx', key: r.key } : { tipo: 'seg', key: r.key })">{{ r.nombre }}</button>
                        <span class="mcp-firmeza">{{ textoFirmeza(r) }}</span>
                    </li>
                </ul>
            </template>
            <h4 class="mcp-h">Consultas</h4>
            <div class="mcp-enlaces">
                <button v-for="(id, i) in dx.visits" :key="id" type="button" class="mcp-enlace" @click="irAVisita(id)">{{ corta(dx.dates[i]) }}</button>
            </div>
        </section>

        <!-- Tratamiento -->
        <section v-else-if="tx" class="mcp-caja" aria-label="Detalle del tratamiento">
            <p class="mcp-sub">Tratamiento</p>
            <h3 class="mcp-titulo">{{ tx.label }}</h3>
            <p class="mcp-meta">
                Recetado {{ tx.prescriptions.length === 1 ? 'una vez' : `${tx.prescriptions.length} veces` }}<template v-if="tx.prescriptions.length > 1">, del {{ fechaLarga(tx.start) }} al {{ fechaLarga(tx.last_prescribed) }}</template><template v-else>, el {{ fechaLarga(tx.start) }}</template>
            </p>
            <p class="mcp-deducido">El sistema no registra suspensiones: que no aparezca en una receta no quiere decir que se suspendió.</p>
            <template v-if="tx.variants.length > 1">
                <h4 class="mcp-h">Escrito de {{ tx.variants.length }} formas</h4>
                <ul class="mcp-lista mcp-lista--suave"><li v-for="v in tx.variants" :key="v">{{ v }}</li></ul>
            </template>
            <h4 class="mcp-h">Tramos</h4>
            <ul class="mcp-lista">
                <li v-for="(s, i) in tx.segments" :key="i">{{ textoTramo(s, anio) }}</li>
            </ul>
            <h4 class="mcp-h">Recetas</h4>
            <ul class="mcp-lista">
                <li v-for="(p, i) in [...tx.prescriptions].reverse()" :key="i">
                    <button type="button" class="mcp-enlace mcp-enlace--fila" @click="irAVisita(p.visit_id)">{{ textoReceta(p) }}</button>
                </li>
            </ul>
            <template v-if="relaciones.length">
                <h4 class="mcp-h">Diagnósticos de esas consultas (deducido)</h4>
                <ul class="mcp-lista">
                    <li v-for="r in relaciones" :key="r.key">
                        <button type="button" class="mcp-enlace" @click="emit('elegir', { tipo: 'dx', key: r.key })">{{ r.nombre }}</button>
                        <span class="mcp-firmeza">{{ textoFirmeza(r) }}</span>
                    </li>
                </ul>
            </template>
        </section>

        <!-- Estudio -->
        <section v-else-if="estudio" class="mcp-caja" aria-label="Detalle del estudio">
            <p class="mcp-sub">{{ tipoEstudio }} · {{ fechaLarga(estudio.date) }}</p>
            <h3 class="mcp-titulo">{{ estudio.title }}</h3>
            <p v-if="estudio.out_of_range" class="mcp-aviso">{{ textoFuera(estudio) }}</p>
            <p v-if="evento?.subtitle" class="mcp-meta">{{ evento.subtitle }}</p>
            <p v-if="estudio.visit_id === null" class="mcp-meta">
                <v-icon size="16" icon="mdi-link-off" class="mr-1" />No vinculado a consulta
            </p>
            <div class="mcp-acciones">
                <v-btn
                    v-if="estudio.visit_id !== null"
                    class="text-none" variant="tonal" rounded="pill" size="small" prepend-icon="mdi-eye"
                    @click="emit('abrir-consulta', estudio.visit_id)"
                >Abrir la consulta</v-btn>
                <v-btn
                    v-if="estudio.type === 'result' && (evento?.raw?.file || evento?.raw?.link)"
                    class="text-none" variant="tonal" rounded="pill" size="small" prepend-icon="mdi-download"
                    @click="emit('descargar', evento.id)"
                >Descargar</v-btn>
                <v-btn
                    v-if="estudio.type === 'result' && puedeResumen && evento?.raw"
                    class="text-none" variant="tonal" rounded="pill" size="small" prepend-icon="mdi-auto-fix"
                    @click="emit('resumen', evento.raw)"
                >Resumen IA</v-btn>
                <v-btn
                    v-if="estudio.type === 'biosignal' && evento?.raw?.status === 'ready' && puedeBiosenal"
                    class="text-none" variant="tonal" rounded="pill" size="small" prepend-icon="mdi-chart-line"
                    @click="verBiosenal"
                >Ver estudio</v-btn>
                <v-chip v-if="estudio.type === 'biosignal' && evento?.raw?.status && evento.raw.status !== 'ready'" size="small" variant="tonal">{{ estadoBiosenal }}</v-chip>
            </div>
        </section>

        <!-- Seguimiento (renglón de estudios o de signos) -->
        <section v-else-if="seg" class="mcp-caja" aria-label="Detalle del seguimiento">
            <p class="mcp-sub">Seguimiento</p>
            <h3 class="mcp-titulo">{{ seg.nombre }}</h3>
            <template v-if="seg.estudios">
                <p class="mcp-meta">{{ seg.estudios.length }} {{ seg.estudios.length === 1 ? 'estudio' : 'estudios' }}<template v-if="seg.fuera"> · {{ seg.fuera }} con valor fuera de rango</template></p>
                <ul class="mcp-lista">
                    <li v-for="s in (verTodos ? seg.estudios : seg.estudios.slice(0, LIMITE_ESTUDIOS))" :key="s.ref" :class="{ 'mcp-aviso': s.out_of_range }">
                        <button type="button" class="mcp-enlace mcp-enlace--fila" @click="emit('elegir', { tipo: 'estudio', ref: s.ref })">{{ corta(s.date) }} · {{ s.title }}</button>
                    </li>
                </ul>
                <button
                    v-if="seg.estudios.length > LIMITE_ESTUDIOS"
                    type="button"
                    class="mcp-mas"
                    @click="verTodos = !verTodos"
                >{{ verTodos ? 'Ver solo los más recientes' : `Ver los ${seg.estudios.length} estudios` }}</button>
                <template v-if="seg.relaciones.length">
                    <h4 class="mcp-h">Diagnósticos de las consultas ligadas (deducido)</h4>
                    <div class="mcp-enlaces">
                        <button v-for="r in seg.relaciones" :key="r.key" type="button" class="mcp-enlace" @click="emit('elegir', { tipo: 'dx', key: r.key })">{{ r.nombre }}</button>
                    </div>
                </template>
                <p v-else class="mcp-deducido">Ningún estudio de este renglón está ligado a una consulta con diagnóstico.</p>
            </template>
            <template v-else>
                <p class="mcp-meta">{{ seg.total }} {{ seg.total === 1 ? 'registro' : 'registros' }}</p>
                <ul class="mcp-lista">
                    <li v-for="p in seg.puntos" :key="p.fecha">
                        <button v-if="visitaDe(p.fecha)" type="button" class="mcp-enlace mcp-enlace--fila" @click="irAVisita(visitaDe(p.fecha).id)">{{ corta(p.fecha) }} · {{ p.valor }} {{ seg.signo.unidad }}</button>
                        <span v-else>{{ corta(p.fecha) }} · {{ p.valor }} {{ seg.signo.unidad }} <span class="mcp-firmeza">({{ p.fuente }})</span></span>
                    </li>
                </ul>
                <p class="mcp-deducido">Los signos se toman en cada visita; no se ligan a un diagnóstico.</p>
            </template>
        </section>

        <div v-else class="mcp-caja mcp-caja--vacia">
            Toca una visita para ver qué cambió ese día, o un diagnóstico o un tratamiento para ver con qué se relaciona.
        </div>
    </div>
</template>

<style scoped>
.mcp { --acento: var(--v-theme-primary); --tinta: var(--v-theme-on-surface); }
.mcp-caja { border: 1px solid rgba(var(--tinta), 0.12); border-radius: 16px; padding: 18px; background: rgb(var(--v-theme-surface)); }
.mcp-caja--vacia { border-style: dashed; color: rgba(var(--tinta), 0.65); font-size: 14px; }
.mcp-sub { margin: 0; font-size: 13px; color: rgba(var(--tinta), 0.6); }
.mcp-titulo { margin: 4px 0 2px; font-size: 18px; line-height: 1.25; font-weight: 600; word-break: break-word; }
.mcp-meta { margin: 0 0 8px; font-size: 14px; color: rgba(var(--tinta), 0.65); display: flex; align-items: center; flex-wrap: wrap; }
.mcp-motivo { margin: 4px 0 10px; font-size: 14px; color: rgba(var(--tinta), 0.8); }
.mcp-deducido {
    margin: 6px 0 10px; padding: 8px 10px; border-radius: 10px; font-size: 12.5px; line-height: 1.45;
    background: rgba(var(--tinta), 0.04); color: rgba(var(--tinta), 0.7);
}
.mcp-h { margin: 14px 0 6px; font-size: 13px; font-weight: 600; color: rgba(var(--tinta), 0.62); }
.mcp-lista { margin: 0; padding: 0; list-style: none; display: flex; flex-direction: column; gap: 6px; font-size: 14px; }
.mcp-lista--suave { color: rgba(var(--tinta), 0.7); font-size: 13.5px; }
.mcp-aviso { color: rgb(var(--v-theme-error)); }
.mcp-enlaces { display: flex; flex-wrap: wrap; gap: 6px; }
.mcp-enlace {
    padding: 4px 10px; border-radius: 999px; border: 1px solid rgba(var(--tinta), 0.14); background: transparent;
    font: inherit; font-size: 13.5px; color: rgb(var(--tinta)); cursor: pointer; text-align: left;
}
.mcp-enlace:hover { border-color: rgb(var(--acento)); color: rgb(var(--acento)); }
.mcp-enlace--fila { border-radius: 10px; width: 100%; color: inherit; }
.mcp-firmeza { display: block; margin: 2px 0 0 2px; font-size: 12px; color: rgba(var(--tinta), 0.55); }
.mcp-acciones { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 16px; }
.mcp-nota { font-size: 12.5px; color: rgba(var(--tinta), 0.6); }
.mcp-enlace--principal { border-color: rgba(var(--acento), 0.6); }
.mcp-principal { color: rgb(var(--acento)); font-weight: 600; }
.mcp-mas {
    margin-top: 8px; padding: 4px 0; border: 0; background: none; cursor: pointer; font: inherit; font-size: 13px;
    font-weight: 600; color: rgb(var(--acento));
}
</style>
