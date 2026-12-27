<script setup>
import { computed, ref, watch } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import { useSnackbar } from '@/composables/useSnackbar'
import { useConfirmDialog } from '@/composables/useConfirmDialog'
import ClinicalBackground from '@/Components/V2/ClinicalBackground.vue'
import EmptyState from '@/Components/V2/EmptyState.vue'
import DateTextField from '@/Components/V2/DateTextField.vue'
import { matchesSearch } from '@/Utils/searchText'
import { useLocale } from '@/composables/useLocale'

const { tr } = useLocale()

const props = defineProps({
    patient: { type: Object, required: true },
    antecedents: { type: Array, default: () => [] },
    showSummary: { type: Boolean, default: true },
})

const emit = defineEmits(['updated'])

const snackbar = useSnackbar()
const confirmDialog = useConfirmDialog()

const search = ref('')
const typeFilter = ref(null)

const typeOptions = [
    { title: tr('Todos'), value: null },
    { title: tr('Patológico'), value: 'PATOLOGICO' },
    { title: tr('No patológico'), value: 'NO_PATOLOGICO' },
    { title: tr('Quirúrgico'), value: 'QUIRURGICO' },
    { title: tr('Ginecológico'), value: 'GINECOLOGICO' },
    { title: tr('Heredofamiliar'), value: 'HEREDOFAMILIAR' },
]

const filtered = computed(() => {
    let data = props.antecedents
    if (typeFilter.value) data = data.filter(a => a.antecedent_type === typeFilter.value)
    const q = String(search.value || '').trim()
    if (q) data = data.filter(a => matchesSearch(q, a.description))
    return data
})

const groupedAntecedents = computed(() => {
    const groups = {}
    props.antecedents.forEach(a => {
        const type = a.antecedent_type
        if (!groups[type]) groups[type] = { type, items: [] }
        groups[type].items.push({ description: a.description })
    })
    return Object.values(groups)
})

const isFemale = computed(() => props.patient.sex === 'F')

const dialogOpen = ref(false)
const editing = ref(null)

// "Desde" es un solo campo libre: año (1980), mes/año (03/1980) o fecha completa (15/03/1980).
// Fecha completa → since_date; lo demás → since_text. Ya no se propone la fecha de hoy: quedaba
// guardada como "desde hoy" aunque el médico no la capturara (comentario de una médica usuaria, 2026-10-14).
const sinceInput = ref('')
function sinceToInput(row) {
    if (row?.since_text) return row.since_text
    const m = String(row?.since_date || '').match(/^(\d{4})-(\d{2})-(\d{2})/)
    return m ? `${m[3]}/${m[2]}/${m[1]}` : ''
}
function applySinceInput() {
    const t = String(sinceInput.value || '').trim()
    const m = t.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/)
    if (m) {
        form.since_date = `${m[3]}-${m[2].padStart(2, '0')}-${m[1].padStart(2, '0')}`
        form.since_text = ''
    } else {
        form.since_date = null
        form.since_text = t
    }
}

// Valores en blanco del formulario. "Nuevo antecedente" los aplica explícitamente: form.reset()
// NO sirve, porque Inertia toma como "valores iniciales" lo último que se guardó con éxito y el
// diálogo nuevo abría con el texto del antecedente recién editado (p. ej. "Alergias" en No
// patológico o "Hipertensión" en Heredofamiliar; comentario de una médica usuaria 2026-10-20).
const BLANK = {
    antecedent_type: 'PATOLOGICO',
    description: '',
    is_denied: false,
    since_date: null,
    since_text: '',
    fur: null, menarca: null, gestas: null, partos: null, cesareas: null, abortos: null, ivsa: null, mpf: null,
    ciclos_regulares: null, duracion_ciclo: null, dias_sangrado: null, ritmo: null, dismenorrea: null, lui: null,
    embarazos_ectopicos: null, fup: null, fuc: null, causa_cesarea: null, fua: null, lactancia: null,
    tiempo_lactancia: null, pap_fecha: null, pap_resultado: null, mamografia_fecha: null, mamografia_resultado: null,
    notas_ginecologicas: null,
}

function blankForm(type = 'PATOLOGICO') {
    Object.assign(form, BLANK, { antecedent_type: type })
    form.clearErrors()
    presetDescription.value = null
    sinceInput.value = ''
}

const form = useForm({
    antecedent_type: 'PATOLOGICO',
    description: '',
    is_denied: false,
    since_date: null,
    since_text: '',
    fur: null,
    menarca: null,
    gestas: null,
    partos: null,
    cesareas: null,
    abortos: null,
    ivsa: null,
    mpf: null,
    ciclos_regulares: null,
    duracion_ciclo: null,
    dias_sangrado: null,
    ritmo: null,
    dismenorrea: null,
    lui: null,
    embarazos_ectopicos: null,
    fup: null,
    fuc: null,
    causa_cesarea: null,
    fua: null,
    lactancia: null,
    tiempo_lactancia: null,
    pap_fecha: null,
    pap_resultado: null,
    mamografia_fecha: null,
    mamografia_resultado: null,
    notas_ginecologicas: null,
})

const mpfOptions = [
    { title: tr('Ninguno'), value: '' },
    { title: tr('DIU'), value: 'DIU' },
    { title: tr('Implante subdérmico'), value: 'Implante subdérmico' },
    { title: tr('OTB'), value: 'OTB' },
    { title: tr('Hormonal oral'), value: 'Hormonal oral' },
    { title: tr('Hormonal inyectable'), value: 'Hormonal inyectable' },
    { title: tr('Parche transdérmico'), value: 'Parche transdérmico' },
    { title: tr('Anillo vaginal'), value: 'Anillo vaginal' },
    { title: tr('Preservativo'), value: 'Preservativo' },
    { title: tr('Vasectomía (pareja)'), value: 'Vasectomía (pareja)' },
    { title: tr('Ritmo/Natural'), value: 'Ritmo/Natural' },
    { title: tr('Otro'), value: 'Otro' },
]

const dismenorreaOptions = [
    { title: tr('Ninguna'), value: 'Ninguna' },
    { title: tr('Leve'), value: 'Leve' },
    { title: tr('Moderada'), value: 'Moderada' },
    { title: tr('Severa'), value: 'Severa' },
]

const boolOptions = [
    { title: tr('Sí'), value: true },
    { title: tr('No'), value: false },
]

// Acceso rápido propio de cada tipo: con el filtro en un tipo solo salen las suyas.
const quickByType = {
    PATOLOGICO: [
        { label: tr('Diabetes'), description: 'Diabetes Mellitus' },
        { label: tr('Hipertensión'), description: 'Hipertensión arterial' },
        { label: tr('Alergias'), description: 'Alergias' },
        { label: tr('Asma'), description: 'Asma' },
        { label: tr('Hipotiroidismo'), description: 'Hipotiroidismo' },
    ],
    NO_PATOLOGICO: [
        { label: tr('Tabaquismo'), description: 'Tabaquismo' },
        { label: tr('Alcoholismo'), description: 'Alcoholismo' },
        { label: tr('Toxicomanías'), description: 'Toxicomanías' },
    ],
    QUIRURGICO: [
        { label: tr('Cesárea'), description: 'Cesárea' },
        { label: tr('OTB'), description: 'OTB' },
        { label: tr('Apendicectomía'), description: 'Apendicectomía' },
        { label: tr('Colecistectomía'), description: 'Colecistectomía' },
    ],
    HEREDOFAMILIAR: [
        { label: tr('Cáncer de mama'), description: 'Cáncer de mama' },
        { label: tr('Cáncer de ovario'), description: 'Cáncer de ovario' },
        { label: tr('Cáncer cervicouterino'), description: 'Cáncer cervicouterino' },
        { label: tr('Diabetes'), description: 'Diabetes Mellitus' },
    ],
}

const quickGroups = computed(() => Object.entries(quickByType)
    .filter(([type]) => !typeFilter.value || typeFilter.value === type)
    .map(([type, items]) => ({ type, label: getTypeLabel(type), items })))

// Texto que puso un botón de acceso rápido: si el médico cambia el Tipo en el diálogo, ese texto
// ya no corresponde y se limpia (lo escrito a mano se respeta).
const presetDescription = ref(null)
watch(() => form.antecedent_type, () => {
    if (!editing.value && presetDescription.value !== null && form.description === presetDescription.value) {
        form.description = ''
        form.is_denied = false
        presetDescription.value = null
    }
})

const quickAntecedents = [
    { label: tr('Diabetes'), type: 'PATOLOGICO', description: 'Diabetes Mellitus' },
    { label: tr('Hipertension'), type: 'PATOLOGICO', description: 'Hipertension Arterial' },
    { label: tr('Alergias'), type: 'PATOLOGICO', description: 'Alergias' },
    { label: tr('Tabaquismo'), type: 'NO_PATOLOGICO', description: 'Tabaquismo' },
    { label: tr('Alcoholismo'), type: 'NO_PATOLOGICO', description: 'Alcoholismo' },
]

const deniedDescriptions = computed(() => {
    return new Set(
        props.antecedents
            .filter(a => a.is_denied)
            .map(a => a.description)
    )
})

const pendingQuickDenials = computed(() => {
    return quickAntecedents.filter(
        a => !deniedDescriptions.value.has(`Niega ${a.description}`)
    )
})

const allCommonDenied = computed(() => pendingQuickDenials.value.length === 0)

function openCreate() {
    editing.value = null
    blankForm(typeFilter.value || 'PATOLOGICO')
    dialogOpen.value = true
}

function openEdit(row) {
    editing.value = row
    form.antecedent_type = row.antecedent_type
    form.description = row.description
    form.is_denied = row.is_denied || false
    form.since_date = row.since_date || null
    form.since_text = row.since_text || ''
    sinceInput.value = sinceToInput(row)
    form.fur = row.fur || null
    form.menarca = row.menarca ?? null
    form.gestas = row.gestas ?? null
    form.partos = row.partos ?? null
    form.cesareas = row.cesareas ?? null
    form.abortos = row.abortos ?? null
    form.ivsa = row.ivsa ?? null
    form.mpf = row.mpf || null
    form.ciclos_regulares = row.ciclos_regulares ?? null
    form.duracion_ciclo = row.duracion_ciclo ?? null
    form.dias_sangrado = row.dias_sangrado ?? null
    form.ritmo = row.ritmo || null
    form.dismenorrea = row.dismenorrea || null
    form.lui = row.lui || null
    form.embarazos_ectopicos = row.embarazos_ectopicos ?? null
    form.fup = row.fup || null
    form.fuc = row.fuc || null
    form.causa_cesarea = row.causa_cesarea || null
    form.fua = row.fua || null
    form.lactancia = row.lactancia ?? null
    form.tiempo_lactancia = row.tiempo_lactancia || null
    form.pap_fecha = row.pap_fecha || null
    form.pap_resultado = row.pap_resultado || null
    form.mamografia_fecha = row.mamografia_fecha || null
    form.mamografia_resultado = row.mamografia_resultado || null
    form.notas_ginecologicas = row.notas_ginecologicas || null
    dialogOpen.value = true
}

function quickAdd(antecedent, isDenied = false) {
    editing.value = null
    blankForm(antecedent.type)
    form.description = isDenied ? `Niega ${antecedent.description}` : antecedent.description
    form.is_denied = isDenied
    presetDescription.value = form.description
    dialogOpen.value = true
}

const denyingAll = ref(false)

async function denyAllCommon() {
    if (denyingAll.value) return

    const pending = pendingQuickDenials.value
    if (pending.length === 0) {
        snackbar.show(tr('Los antecedentes comunes ya fueron negados'), 'info')
        return
    }

    denyingAll.value = true
    const total = pending.length

    for (const antecedent of pending) {
        await new Promise((resolve) => {
            const tempForm = useForm({
                antecedent_type: antecedent.type,
                description: `Niega ${antecedent.description}`,
                is_denied: true,
                since_date: null,
                since_text: '',
                fur: null,
                menarca: null,
                gestas: null,
                partos: null,
                cesareas: null,
                abortos: null,
            })
            tempForm.post(route('v2.patients.antecedents.store', props.patient.id), {
                preserveScroll: true,
                preserveState: true,
                onFinish: resolve,
            })
        })
    }

    denyingAll.value = false
    snackbar.show(tr`${total} antecedente(s) negado(s) correctamente`, 'success')
    emit('updated')
}

function submit() {
    if (form.antecedent_type === 'GINECOLOGICO') {
        const descParts = []
        if (form.menarca != null) descParts.push(`Menarca: ${form.menarca} años`)
        if (form.ivsa != null) descParts.push(`IVSA: ${form.ivsa} años`)
        if (form.fur) descParts.push(`FUR: ${new Date(form.fur + 'T00:00:00').toLocaleDateString('es-MX')}`)
        if (form.mpf) descParts.push(`MPF: ${form.mpf}`)
        const gpa = []
        if (form.gestas != null) gpa.push(`G:${form.gestas}`)
        if (form.partos != null) gpa.push(`P:${form.partos}`)
        if (form.cesareas != null) gpa.push(`C:${form.cesareas}`)
        if (form.abortos != null) gpa.push(`A:${form.abortos}`)
        if (form.embarazos_ectopicos != null) gpa.push(`E:${form.embarazos_ectopicos}`)
        if (gpa.length > 0) descParts.push(gpa.join(' '))
        if (form.ciclos_regulares != null) descParts.push(`Ciclos: ${form.ciclos_regulares ? 'Regulares' : 'Irregulares'}`)
        if (form.dismenorrea && form.dismenorrea !== 'Ninguna') descParts.push(`Dismenorrea: ${form.dismenorrea}`)
        if (form.pap_resultado) descParts.push(`PAP: ${form.pap_resultado}`)
        if (form.notas_ginecologicas) descParts.push(form.notas_ginecologicas)
        if (descParts.length > 0) form.description = descParts.join(' | ')
    }

    applySinceInput()
    const toISO = (v) => v ? new Date(v).toISOString().slice(0, 10) : null
    const dateFields = ['since_date', 'fur', 'fup', 'fuc', 'fua', 'pap_fecha', 'mamografia_fecha']
    const originals = {}
    dateFields.forEach(f => {
        originals[f] = form[f]
        form[f] = toISO(form[f])
    })

    if (!editing.value) {
        form.post(route('v2.patients.antecedents.store', props.patient.id), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                dialogOpen.value = false
                blankForm()
                snackbar.show('Antecedente creado correctamente', 'success')
                emit('updated')
            },
            onError: () => { dateFields.forEach(f => { form[f] = originals[f] }) },
        })
        return
    }

    form.put(route('v2.patients.antecedents.update', [props.patient.id, editing.value.id]), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            dialogOpen.value = false
            snackbar.show(tr('Antecedente actualizado correctamente'), 'success')
            emit('updated')
        },
        onError: () => { dateFields.forEach(f => { form[f] = originals[f] }) },
    })
}

async function destroyRow(row) {
    const ok = await confirmDialog.confirm({ message: tr('¿Eliminar este antecedente?') })
    if (!ok) return
    router.delete(route('v2.patients.antecedents.destroy', [props.patient.id, row.id]), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => emit('updated'),
    })
}

function formatDateMx(value) {
    if (!value) return null
    // Laravel serializa fechas como "2026-05-06T00:00:00.000000Z".
    // Tomamos solo YYYY-MM-DD y le ponemos hora local para evitar shift por timezone.
    const datePart = String(value).slice(0, 10)
    if (!/^\d{4}-\d{2}-\d{2}$/.test(datePart)) return null
    const d = new Date(datePart + 'T00:00:00')
    if (isNaN(d.getTime())) return null
    return d.toLocaleDateString('es-MX')
}

function getTypeColor(type) {
    const map = { PATOLOGICO: 'error', NO_PATOLOGICO: 'success', QUIRURGICO: 'warning', GINECOLOGICO: 'info', HEREDOFAMILIAR: 'secondary' }
    return map[type] || 'grey'
}

function getTypeLabel(type) {
    const map = { PATOLOGICO: tr('Patológico'), NO_PATOLOGICO: tr('No patológico'), QUIRURGICO: tr('Quirúrgico'), GINECOLOGICO: tr('Ginecológico'), HEREDOFAMILIAR: tr('Heredofamiliar') }
    return map[type] || type
}

function formatGyneInfo(a) {
    const parts = []
    if (a.menarca != null) parts.push(tr`Menarca: ${a.menarca}a`)
    if (a.ivsa != null) parts.push(tr`IVSA: ${a.ivsa}a`)
    const furFmt = formatDateMx(a.fur)
    if (furFmt) parts.push(tr`FUR: ${furFmt}`)
    if (a.mpf) parts.push(tr`MPF: ${a.mpf}`)
    const gpa = []
    if (a.gestas != null) gpa.push(`G:${a.gestas}`)
    if (a.partos != null) gpa.push(`P:${a.partos}`)
    if (a.cesareas != null) gpa.push(`C:${a.cesareas}`)
    if (a.abortos != null) gpa.push(`A:${a.abortos}`)
    if (a.embarazos_ectopicos != null) gpa.push(`E:${a.embarazos_ectopicos}`)
    if (gpa.length) parts.push(gpa.join(' '))
    if (a.ciclos_regulares != null) parts.push(a.ciclos_regulares ? tr('Regulares') : tr('Irregulares'))
    if (a.dismenorrea && a.dismenorrea !== 'Ninguna') parts.push(tr`Dism: ${a.dismenorrea}`)
    if (a.pap_resultado) parts.push(`PAP: ${a.pap_resultado}`)
    if (a.mamografia_resultado) parts.push(tr`Mamogr: ${a.mamografia_resultado}`)
    return parts.length > 0 ? parts.join(' | ') : null
}
</script>

<template>
    <div>
        <div class="d-flex justify-end mb-4">
            <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="openCreate">Nuevo antecedente</v-btn>
        </div>

        <ClinicalBackground v-if="showSummary" :antecedents="groupedAntecedents" :editable="false" class="mb-4" />

        <v-card rounded="xl" elevation="0" border class="pa-4 mb-4">
            <div class="d-flex align-center justify-space-between mb-2">
                <p class="text-subtitle-2 font-weight-medium">Acceso rápido</p>
                <v-btn
                    size="small"
                    variant="outlined"
                    prepend-icon="mdi-close-circle"
                    :disabled="allCommonDenied || denyingAll"
                    :loading="denyingAll"
                    @click="denyAllCommon"
                >
                    {{ allCommonDenied ? 'Comunes ya negados' : 'Negar Comunes' }}
                </v-btn>
            </div>
            <div v-for="g in quickGroups" :key="g.type" class="d-flex flex-wrap align-center ga-2 mb-2">
                <span class="text-caption text-medium-emphasis" style="min-width: 110px;">{{ g.label }}</span>
                <v-btn
                    v-for="a in g.items"
                    :key="g.type + a.label"
                    size="small"
                    variant="outlined"
                    :color="getTypeColor(g.type)"
                    @click="quickAdd({ ...a, type: g.type }, false)"
                    @contextmenu.prevent="quickAdd({ ...a, type: g.type }, true)"
                >
                    {{ a.label }}
                </v-btn>
            </div>
            <p class="text-caption text-medium-emphasis mt-2">Click derecho para negar</p>
        </v-card>

        <v-card rounded="xl" elevation="0" border class="pa-4">
            <div class="d-flex ga-3 mb-4 flex-wrap">
                <v-text-field
                    v-model="search"
                    placeholder="Buscar descripción..."
                    variant="outlined"
                    density="compact"
                    prepend-inner-icon="mdi-magnify"
                    hide-details
                    style="max-width: 360px;"
                />
                <v-select
                    v-model="typeFilter"
                    :items="typeOptions"
                    item-title="title"
                    item-value="value"
                    variant="outlined"
                    density="compact"
                    hide-details
                    style="max-width: 220px;"
                />
            </div>

            <EmptyState
                v-if="filtered.length === 0"
                icon="mdi-clipboard-text-outline"
                title="Sin antecedentes"
                subtitle="Agrega antecedentes clinicos para este paciente."
            />

            <v-table v-else hover>
                <thead>
                    <tr>
                        <th style="width: 140px;">Tipo</th>
                        <th>Descripción</th>
                        <th style="width: 140px;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in filtered" :key="row.id">
                        <td>
                            <v-chip v-if="row.is_denied" size="small" color="grey" variant="flat">Negado</v-chip>
                            <v-chip v-else size="small" :color="getTypeColor(row.antecedent_type)" variant="flat">{{ getTypeLabel(row.antecedent_type) }}</v-chip>
                        </td>
                        <td>
                            <div :class="{ 'text-decoration-line-through text-medium-emphasis': row.is_denied }">
                                {{ row.description }}
                            </div>
                            <div v-if="row.antecedent_type === 'GINECOLOGICO' && formatGyneInfo(row)" class="text-caption text-info mt-1">
                                {{ formatGyneInfo(row) }}
                            </div>
                            <div class="text-caption text-medium-emphasis mt-1">
                                <span v-if="formatDateMx(row.since_date) && row.since_text">Desde: {{ formatDateMx(row.since_date) }} - {{ row.since_text }}</span>
                                <span v-else-if="formatDateMx(row.since_date)">Desde: {{ formatDateMx(row.since_date) }}</span>
                                <span v-else-if="row.since_text">Desde: {{ row.since_text }}</span>
                            </div>
                        </td>
                        <td>
                            <v-btn icon="mdi-pencil" size="small" variant="text" @click="openEdit(row)" />
                            <v-btn icon="mdi-delete" size="small" variant="text" color="error" @click="destroyRow(row)" />
                        </td>
                    </tr>
                </tbody>
            </v-table>
        </v-card>

        <v-dialog v-model="dialogOpen" max-width="900" persistent scrollable>
            <v-card rounded="xl">
                <v-card-title class="text-h6">{{ editing ? 'Editar antecedente' : 'Nuevo antecedente' }}</v-card-title>
                <v-card-text class="pa-4">
                    <v-row dense class="mb-3">
                        <v-col cols="12" sm="4">
                            <v-select
                                v-model="form.antecedent_type"
                                :items="typeOptions.filter(o => o.value)"
                                item-title="title"
                                item-value="value"
                                label="Tipo"
                                variant="outlined"
                                density="compact"
                            />
                        </v-col>
                        <v-col cols="12" sm="8">
                            <v-text-field
                                v-model="sinceInput"
                                label="Desde"
                                variant="outlined"
                                density="compact"
                                placeholder="1980, 03/1980, 15/03/1980 o 'desde la infancia'"
                                hint="Año, mes/año, fecha completa o texto"
                                persistent-hint
                            />
                        </v-col>
                    </v-row>

                    <v-textarea v-model="form.description" label="Descripción" variant="outlined" density="compact" rows="3" class="mb-3" />

                    <v-card v-if="isFemale && form.antecedent_type === 'GINECOLOGICO'" variant="tonal" color="info" class="pa-4">
                        <p class="text-subtitle-2 font-weight-medium mb-3">Datos Ginecológicos</p>
                        <v-row dense>
                            <v-col cols="6" sm="3">
                                <v-text-field v-model.number="form.menarca" label="Menarca (edad)" type="number" variant="outlined" density="compact" min="0" max="30" />
                            </v-col>
                            <v-col cols="6" sm="3">
                                <v-text-field v-model.number="form.ivsa" label="IVSA (edad)" type="number" variant="outlined" density="compact" min="0" max="99" />
                            </v-col>
                            <v-col cols="12" sm="6">
                                <DateTextField v-model="form.fur" label="FUR" />
                            </v-col>
                        </v-row>
                        <v-row dense>
                            <v-col cols="12" sm="4">
                                <v-select v-model="form.mpf" :items="mpfOptions" label="MPF" variant="outlined" density="compact" clearable />
                            </v-col>
                            <v-col cols="6" sm="4">
                                <v-select v-model="form.ciclos_regulares" :items="boolOptions" label="Ciclos regulares" variant="outlined" density="compact" clearable />
                            </v-col>
                            <v-col cols="6" sm="4">
                                <v-text-field v-model="form.ritmo" label="Ritmo" v-contexto:ginecologia variant="outlined" density="compact" placeholder="ej. 28 x 4" />
                            </v-col>
                        </v-row>
                        <v-row dense>
                            <v-col cols="6" sm="3">
                                <v-text-field v-model.number="form.duracion_ciclo" label="Duración ciclo (días)" type="number" variant="outlined" density="compact" min="15" max="60" />
                            </v-col>
                            <v-col cols="6" sm="3">
                                <v-text-field v-model.number="form.dias_sangrado" label="Días sangrado" type="number" variant="outlined" density="compact" min="1" max="15" />
                            </v-col>
                            <v-col cols="6" sm="3">
                                <v-select v-model="form.dismenorrea" :items="dismenorreaOptions" label="Dismenorrea" variant="outlined" density="compact" clearable />
                            </v-col>
                            <v-col cols="6" sm="3">
                                <v-text-field v-model="form.lui" label="LUI" variant="outlined" density="compact" />
                            </v-col>
                        </v-row>

                        <v-divider class="my-3" />

                        <p class="text-subtitle-2 font-weight-medium mb-3">Historia Obstétrica</p>
                        <v-row dense>
                            <v-col cols="4" sm="2">
                                <v-text-field v-model.number="form.gestas" label="Gestas" type="number" variant="outlined" density="compact" min="0" />
                            </v-col>
                            <v-col cols="4" sm="2">
                                <v-text-field v-model.number="form.partos" label="Partos" type="number" variant="outlined" density="compact" min="0" />
                            </v-col>
                            <v-col cols="4" sm="2">
                                <v-text-field v-model.number="form.cesareas" label="Cesáreas" type="number" variant="outlined" density="compact" min="0" />
                            </v-col>
                            <v-col cols="4" sm="2">
                                <v-text-field v-model.number="form.abortos" label="Abortos" type="number" variant="outlined" density="compact" min="0" />
                            </v-col>
                            <v-col cols="4" sm="2">
                                <v-text-field v-model.number="form.embarazos_ectopicos" label="Ectópicos" type="number" variant="outlined" density="compact" min="0" />
                            </v-col>
                        </v-row>
                        <v-row dense>
                            <v-col cols="6" sm="4">
                                <DateTextField v-model="form.fup" label="FUP (últ. parto)" />
                            </v-col>
                            <v-col cols="6" sm="4">
                                <DateTextField v-model="form.fuc" label="FUC (últ. cesárea)" />
                            </v-col>
                            <v-col cols="12" sm="4">
                                <v-text-field v-model="form.causa_cesarea" label="Causa cesárea" variant="outlined" density="compact" />
                            </v-col>
                        </v-row>
                        <v-row dense>
                            <v-col cols="6" sm="4">
                                <DateTextField v-model="form.fua" label="FUA (últ. aborto)" />
                            </v-col>
                            <v-col cols="6" sm="4">
                                <v-select v-model="form.lactancia" :items="boolOptions" label="Lactancia" variant="outlined" density="compact" clearable />
                            </v-col>
                            <v-col cols="12" sm="4">
                                <v-text-field v-model="form.tiempo_lactancia" label="Tiempo lactancia" variant="outlined" density="compact" placeholder="ej. 6 meses" />
                            </v-col>
                        </v-row>

                        <v-divider class="my-3" />

                        <p class="text-subtitle-2 font-weight-medium mb-3">Estudios de Tamizaje</p>
                        <v-row dense>
                            <v-col cols="6" sm="3">
                                <DateTextField v-model="form.pap_fecha" label="PAP fecha" />
                            </v-col>
                            <v-col cols="6" sm="3">
                                <v-text-field v-model="form.pap_resultado" label="PAP resultado" variant="outlined" density="compact" />
                            </v-col>
                            <v-col cols="6" sm="3">
                                <DateTextField v-model="form.mamografia_fecha" label="Mamografía fecha" />
                            </v-col>
                            <v-col cols="6" sm="3">
                                <v-text-field v-model="form.mamografia_resultado" label="Mamografía resultado" variant="outlined" density="compact" />
                            </v-col>
                        </v-row>

                        <v-textarea v-model="form.notas_ginecologicas" label="Notas ginecológicas adicionales" variant="outlined" density="compact" rows="2" auto-grow class="mt-3" />
                    </v-card>
                </v-card-text>
                <v-card-actions class="pa-4 pt-0">
                    <v-spacer />
                    <v-btn variant="text" @click="dialogOpen = false">Cancelar</v-btn>
                    <v-btn color="primary" variant="flat" :loading="form.processing" @click="submit">Guardar</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>
