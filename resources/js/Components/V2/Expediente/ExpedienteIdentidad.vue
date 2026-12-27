<script setup>
/**
 * Identidad del paciente en una franja (rediseño del 28-nov-2026): nombre, fecha de nacimiento, edad,
 * sexo y teléfono; debajo los avisos (alergias, lo único en rojo, y diagnósticos activos). Dos
 * acciones a la vista y el resto en el menú de tres puntos. Nunca se esconde.
 */
import { computed } from 'vue'
import { normalizePhoneForWhatsApp } from '@/Utils/whatsapp'
import { fechaLegible } from './fechas'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
    patient: { type: Object, required: true },
    allergyState: { type: Object, default: () => ({ status: 'unknown', allergies: [] }) },
    diagnoses: { type: Array, default: () => [] },
    // [{ key, title, icon, divider? }] — lo que antes eran botones sueltos.
    menu: { type: Array, default: () => [] },
})

const emit = defineEmits(['agregar', 'nueva-consulta', 'menu'])

const nombre = computed(() =>
    [props.patient.first_name, props.patient.paternal_last_name, props.patient.maternal_last_name].filter(Boolean).join(' ')
)
const iniciales = computed(() => `${props.patient.first_name?.[0] || ''}${props.patient.paternal_last_name?.[0] || ''}`.toUpperCase())
const sexo = computed(() => ({ F: tr('Mujer'), M: tr('Hombre') })[props.patient.sex] || null)
const edad = computed(() => (Number.isInteger(props.patient.age) ? `${props.patient.age} ${props.patient.age === 1 ? tr('año') : tr('años')}` : null))

const datos = computed(() => [
    props.patient.birth_date ? fechaLegible(String(props.patient.birth_date).slice(0, 10)) : tr('Sin fecha de nacimiento'),
    edad.value,
    sexo.value,
].filter(Boolean))

const GRAVEDAD = { ANAFILAXIA: tr('anafilaxia'), GRAVE: tr('grave'), MODERADA: tr('moderada'), LEVE: tr('leve') }
const alergias = computed(() => (props.allergyState?.allergies || []).map((a) => ({
    texto: tr`Alergia: ${a.allergen}${GRAVEDAD[a.severity] && a.severity !== 'LEVE' ? tr` (${GRAVEDAD[a.severity]})` : ''}`,
    porConfirmar: a.source === 'paciente',
})))

const VISIBLES = 3
const dxVisibles = computed(() => props.diagnoses.slice(0, VISIBLES))
const dxResto = computed(() => props.diagnoses.slice(VISIBLES))

function whatsapp() {
    const tel = normalizePhoneForWhatsApp(props.patient.mobile_phone)
    if (tel) window.open(`https://wa.me/${tel}`, '_blank', 'noopener,noreferrer')
}
</script>

<template>
    <header class="ficha">
        <div class="ficha__fila">
            <v-avatar size="52" color="surface-variant" class="ficha__ini">
                <v-img v-if="patient.profile_photo_path" :src="`/storage/${patient.profile_photo_path}`" :alt="nombre" cover />
                <span v-else>{{ iniciales }}</span>
            </v-avatar>
            <div class="ficha__quien">
                <h1 class="ficha__nombre">{{ nombre }}</h1>
                <p class="ficha__datos">
                    <span>{{ datos.join(' · ') }}</span>
                    <template v-if="patient.mobile_phone">
                        <span class="ficha__sep" aria-hidden="true">·</span>
                        <span class="num">{{ patient.mobile_phone }}</span>
                        <v-btn
                            icon="mdi-whatsapp"
                            variant="text"
                            size="x-small"
                            class="ml-1"
                            :aria-label="`Escribir por WhatsApp a ${patient.mobile_phone}`"
                            @click="whatsapp"
                        />
                    </template>
                </p>
            </div>
            <div class="ficha__acciones">
                <v-btn variant="tonal" rounded="pill" class="text-none" prepend-icon="mdi-plus" aria-label="Agregar al expediente" @click="emit('agregar')">
                    <span class="d-none d-sm-inline">Agregar al expediente</span><span class="d-sm-none">Agregar</span>
                </v-btn>
                <v-btn color="primary" variant="flat" rounded="pill" class="text-none" prepend-icon="mdi-stethoscope" @click="emit('nueva-consulta')">Nueva consulta</v-btn>
                <v-menu location="bottom end">
                    <template #activator="{ props: menuProps }">
                        <v-btn v-bind="menuProps" icon="mdi-dots-horizontal" variant="text" aria-label="Más acciones del expediente" data-test="mas-acciones" />
                    </template>
                    <v-list density="compact" min-width="240" nav>
                        <template v-for="item in menu" :key="item.key">
                            <v-divider v-if="item.divider" class="my-1" />
                            <v-list-item :prepend-icon="item.icon" :title="item.title" :data-test="`menu-${item.key}`" @click="emit('menu', item.key)" />
                        </template>
                    </v-list>
                </v-menu>
            </div>
        </div>

        <div class="avisos" aria-label="Avisos del paciente">
            <span v-for="(a, i) in alergias" :key="`al${i}`" class="aviso aviso--alerta">
                {{ a.texto }}<small v-if="a.porConfirmar"> · la reportó el paciente</small>
            </span>
            <span v-if="allergyState?.status === 'denied'" class="aviso">Niega alergias</span>
            <span v-else-if="allergyState?.status === 'unknown'" class="aviso">Alergias no interrogadas</span>
            <span v-for="dx in dxVisibles" :key="dx.label" class="aviso" :title="dx.code ? `${dx.code} ${dx.label}` : dx.label">{{ dx.label }}</span>
            <span v-if="dxResto.length" class="aviso" :title="dxResto.map((d) => d.label).join('\n')">y {{ dxResto.length }} más</span>
        </div>
    </header>
</template>

<style scoped>
.ficha { margin-bottom: 18px; }
.ficha__fila { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 16px; margin-bottom: 12px; }
.ficha__ini { color: rgba(var(--v-theme-on-surface), 0.66); font-weight: 650; font-size: 17px; }
.ficha__quien { flex: 1; min-width: 220px; }
.ficha__nombre { margin: 0; font-size: 26px; line-height: 1.15; letter-spacing: -0.02em; font-weight: 650; overflow-wrap: anywhere; }
.ficha__datos { margin: 4px 0 0; color: rgba(var(--v-theme-on-surface), 0.66); display: flex; flex-wrap: wrap; align-items: center; }
.ficha__acciones { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.ficha__acciones .v-btn { letter-spacing: 0; }
.ficha__sep { margin: 0 6px; }
.avisos { display: flex; flex-wrap: wrap; gap: 8px; }
.aviso { padding: 4px 12px; border-radius: 999px; background: rgba(var(--v-theme-on-surface), 0.06); font-size: 13px; color: rgba(var(--v-theme-on-surface), 0.72); }
.aviso--alerta { background: rgb(var(--v-theme-error-container)); color: rgb(var(--v-theme-on-error-container)); font-weight: 600; }
.aviso--alerta small { font-weight: 500; }
.num { font-variant-numeric: tabular-nums; }
@media (max-width: 600px) {
    .ficha__nombre { font-size: 22px; }
    .ficha__acciones { width: 100%; }
    .ficha__acciones .v-btn:not(.v-btn--icon) { flex: 1; }
}
</style>
