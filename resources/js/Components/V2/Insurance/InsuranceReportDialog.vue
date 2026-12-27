<script setup>
/**
 * Informe para aseguradora multi-consulta (2026-10-02).
 * El médico elige hasta 10 consultas: una PRINCIPAL (fechas, Dx actual, signos,
 * exploración, plan) y las demás como evolución del padecimiento. Opus 5.5 llena
 * el formato; los códigos CIE-10/CIE-11 se verifican contra el catálogo oficial.
 */
import { computed, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import axios from 'axios';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const MAX = 10;
const VISIBLE = 10;

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    consultations: { type: Array, default: () => [] },
    aseguradoras: { type: Array, default: () => [] },
    insurances: { type: Array, default: () => [] },
});
const emit = defineEmits(['update:modelValue', 'generated']);

const { smAndDown } = useDisplay();

const open = computed({
    get: () => props.modelValue,
    set: (v) => emit('update:modelValue', v),
});

const step = ref('select'); // select | generating | result
const showAll = ref(false);
const selected = ref([]);
const principalId = ref(null);
const onsetDate = ref('');
const codePreference = ref('auto');
const aseguradora = ref(null);
const error = ref('');
const result = ref(null);

const codeOptions = [
    { value: 'auto', title: tr('Según el formato') },
    { value: 'cie10', title: tr('CIE-10') },
    { value: 'cie11', title: tr('CIE-11') },
    { value: 'both', title: tr('Ambos') },
];

const systemLabel = { icd10: tr('CIE-10'), icd11: tr('CIE-11'), custom: tr('Sin código') };

const checks = [
    { key: 'diagnostico', label: 'Dx', title: tr('Diagnóstico (codificado o en Análisis)') },
    { key: 'codigo', label: 'CIE', title: tr('Código CIE-10 o CIE-11') },
    { key: 'exploracion', label: 'EF', title: tr('Exploración física') },
    { key: 'signos', label: 'SV', title: tr('Signos vitales') },
    { key: 'plan', label: 'Plan', title: tr('Plan o tratamiento') },
];

const visibleConsultations = computed(() =>
    showAll.value ? props.consultations : props.consultations.slice(0, VISIBLE),
);
const byId = computed(() => Object.fromEntries(props.consultations.map((c) => [c.id, c])));
const principal = computed(() => byId.value[principalId.value] || null);

const activeInsurance = computed(() => props.insurances.find((i) => i.is_active) || null);

function fmtDate(iso) {
    if (!iso) return tr('Sin fecha');
    return new Date(iso).toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' });
}

function norm(s) {
    return (s || '').toString().normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
}

function reset() {
    step.value = 'select';
    showAll.value = false;
    error.value = '';
    result.value = null;
    onsetDate.value = '';
    codePreference.value = 'auto';

    // Principal por defecto: la más reciente con Dx + plan; la última suele ser la visita
    // en que el paciente pide el informe y trae pocos datos.
    const recent = props.consultations.slice(0, VISIBLE);
    const best = recent.find((c) => c.completeness?.apta_principal) || recent[0] || null;
    principalId.value = best?.id ?? null;
    selected.value = best ? [best.id] : [];

    const company = norm(activeInsurance.value?.insurance_company);
    const match = company
        ? props.aseguradoras.find((a) => company.includes(norm(a.key)) || company.includes(norm(a.name).split(' ')[0]))
        : null;
    aseguradora.value = match?.key ?? null;
}

watch(open, (v) => v && reset(), { immediate: true });

function toggle(id) {
    if (selected.value.includes(id)) {
        if (id === principalId.value) return; // la principal siempre va
        selected.value = selected.value.filter((x) => x !== id);
    } else if (selected.value.length < MAX) {
        selected.value = [...selected.value, id];
    }
}

function makePrincipal(id) {
    principalId.value = id;
    if (!selected.value.includes(id)) {
        selected.value = selected.value.length < MAX ? [...selected.value, id] : [...selected.value.slice(1), id];
    }
}

/** Marca las consultas que comparten diagnóstico con la principal (la primera + las más recientes). */
function suggest() {
    const p = principal.value;
    if (!p) return;
    const codes = new Set((p.diagnoses || []).filter((d) => d.code).map((d) => `${d.system}:${norm(d.code)}`));
    const texts = new Set((p.diagnoses || []).map((d) => norm(d.description)).filter(Boolean));
    const related = props.consultations.filter((c) => c.id !== p.id && (c.diagnoses || []).some(
        (d) => (d.code && codes.has(`${d.system}:${norm(d.code)}`)) || texts.has(norm(d.description)),
    ));
    if (!related.length) {
        error.value = tr('No encontré otras consultas con el mismo diagnóstico. Selecciónalas a mano.');
        return;
    }
    error.value = '';
    const earliest = related[related.length - 1];
    const pick = [...related.slice(0, MAX - 2), earliest];
    selected.value = [...new Set([p.id, ...pick.map((c) => c.id)])].slice(0, MAX);
    if (related.length > MAX - 1 && !showAll.value) showAll.value = true;
}

const warnings = computed(() => {
    const list = [];
    const c = principal.value?.completeness;
    if (!principal.value) return list;
    if (!c?.diagnostico) {
        list.push({ type: 'error', text: tr('La consulta principal no tiene diagnóstico (ni codificado ni en Análisis). Captúralo o elige otra como principal.') });
        return list;
    }
    if (c.dx_texto) list.push({ type: 'warning', text: tr('El diagnóstico de la consulta principal está solo en texto. La IA propondrá los códigos CIE-10/CIE-11 (verificados contra el catálogo oficial): revísalos en el resultado.') });
    else if (!c.codigo) list.push({ type: 'warning', text: tr('El diagnóstico de la consulta principal no tiene código CIE-10 ni CIE-11. La IA propondrá uno; verifícalo.') });
    if (!c.exploracion) list.push({ type: 'warning', text: tr('La consulta principal no tiene exploración física.') });
    if (!c.signos) list.push({ type: 'warning', text: tr('La consulta principal no tiene signos vitales.') });
    if (!c.plan) list.push({ type: 'warning', text: tr('La consulta principal no tiene plan ni receta.') });
    if (selected.value.length === 1) list.push({ type: 'info', text: tr('Solo elegiste la consulta principal: el informe tendrá poca historia del padecimiento.') });

    const start = activeInsurance.value?.effective_date;
    const onset = onsetDate.value || null;
    if (start && onset && new Date(onset) < new Date(start)) {
        list.push({ type: 'warning', text: tr('La fecha de inicio es anterior a la vigencia de la póliza: la aseguradora puede considerarlo preexistente.') });
    }
    return list;
});

const canGenerate = computed(() =>
    !!principal.value && principal.value.completeness?.diagnostico && !!aseguradora.value && selected.value.length <= MAX,
);

const aseguradoraName = computed(() => props.aseguradoras.find((a) => a.key === aseguradora.value)?.name || '');

async function generate() {
    if (!canGenerate.value) return;
    step.value = 'generating';
    error.value = '';
    try {
        const { data } = await axios.post(
            route('clinical.consultations.informes.generate', principalId.value),
            {
                aseguradora: aseguradora.value,
                consultation_ids: selected.value.filter((id) => id !== principalId.value),
                onset_date: onsetDate.value || null,
                code_preference: codePreference.value,
            },
            { timeout: 330000 },
        );
        result.value = data;
        step.value = 'result';
        emit('generated', data);
    } catch (e) {
        step.value = 'select';
        error.value = e.code === 'ECONNABORTED'
            ? tr('El informe tardó más de 5 minutos. Intenta de nuevo.')
            : (e.response?.data?.error || e.response?.data?.message || tr('No se pudo generar el informe.'));
    }
}

function download() {
    if (result.value?.download_url) window.open(result.value.download_url, '_blank', 'noopener,noreferrer');
}
</script>

<template>
    <v-dialog v-model="open" :max-width="960" :fullscreen="smAndDown" scrollable :persistent="step === 'generating'">
        <v-card rounded="xl">
            <v-card-item>
                <template #prepend>
                    <v-avatar color="primary-container" size="40" rounded="lg">
                        <v-icon color="on-primary-container">mdi-file-document-plus-outline</v-icon>
                    </v-avatar>
                </template>
                <v-card-title class="text-h6">Informe para Aseguradora</v-card-title>
                <v-card-subtitle>Claude Opus 5.5 llena el formato con las consultas que elijas</v-card-subtitle>
                <template #append>
                    <v-btn icon="mdi-close" variant="text" :disabled="step === 'generating'" @click="open = false" />
                </template>
            </v-card-item>

            <v-divider />

            <!-- Paso 1: selección -->
            <v-card-text v-if="step === 'select'" class="pa-4 pa-sm-6">
                <v-alert type="info" variant="tonal" icon="mdi-clipboard-check-outline" class="mb-5" density="comfortable">
                    <div class="text-subtitle-2 font-weight-bold mb-1">Antes de generar</div>
                    <ul class="text-body-2 pl-4">
                        <li>La <strong>consulta principal</strong> (<v-icon size="x-small">mdi-star</v-icon>) debe tener diagnóstico (ideal con código <strong>CIE-10 y/o CIE-11</strong>; si solo está escrito en Análisis, la IA propone el código y tú lo confirmas), exploración física, plan o tratamiento y signos vitales.</li>
                        <li>Las <strong>consultas de evolución</strong> deben mostrar el inicio y la evolución del padecimiento.</li>
                        <li>Datos incompletos o una consulta equivocada pueden provocar el <strong>rechazo del reclamo</strong>.</li>
                    </ul>
                </v-alert>

                <div class="d-flex align-center flex-wrap ga-2 mb-2">
                    <div>
                        <div class="text-subtitle-1 font-weight-medium">1. Consultas</div>
                        <div class="text-caption text-medium-emphasis">
                            Marca hasta {{ MAX }}. La estrella define la principal. Elegidas: {{ selected.length }} / {{ MAX }}
                        </div>
                    </div>
                    <v-spacer />
                    <v-btn variant="tonal" size="small" prepend-icon="mdi-auto-fix" :disabled="!principal" @click="suggest">
                        Sugerir relacionadas
                    </v-btn>
                </div>

                <v-list density="compact" class="bg-transparent py-0" lines="two">
                    <v-list-item
                        v-for="c in visibleConsultations"
                        :key="c.id"
                        rounded="lg"
                        class="mb-1 px-2"
                        :class="c.id === principalId ? 'bg-primary-container' : (selected.includes(c.id) ? 'bg-surface-variant' : '')"
                        @click="toggle(c.id)"
                    >
                        <template #prepend>
                            <v-checkbox-btn
                                :model-value="selected.includes(c.id)"
                                :disabled="!selected.includes(c.id) && selected.length >= MAX"
                                density="compact"
                                @click.stop="toggle(c.id)"
                            />
                        </template>
                        <v-list-item-title class="d-flex align-center flex-wrap ga-2">
                            <span class="font-weight-medium">{{ fmtDate(c.consulted_at) }}</span>
                            <span class="text-medium-emphasis text-truncate" style="max-width: 360px">{{ c.reason || 'Sin motivo' }}</span>
                            <v-chip v-if="c.id === principalId" size="x-small" color="primary" variant="flat">Principal</v-chip>
                        </v-list-item-title>
                        <v-list-item-subtitle class="d-flex align-center flex-wrap ga-1 mt-1">
                            <v-chip
                                v-for="(d, i) in c.diagnoses"
                                :key="i"
                                size="x-small"
                                variant="outlined"
                                :title="d.description"
                            >
                                {{ systemLabel[d.system] || d.system }}{{ d.code ? ` ${d.code}` : '' }} · {{ (d.description || '').slice(0, 28) }}
                            </v-chip>
                            <span v-if="!c.diagnoses?.length && c.dx_text" class="text-caption text-medium-emphasis">
                                <v-icon size="x-small">mdi-text</v-icon> Dx en texto: {{ c.dx_text }}
                            </span>
                            <span v-else-if="!c.diagnoses?.length" class="text-error text-caption">Sin diagnóstico</span>
                        </v-list-item-subtitle>
                        <template #append>
                            <div class="d-none d-sm-flex ga-1 mr-2">
                                <v-chip
                                    v-for="k in checks"
                                    :key="k.key"
                                    size="x-small"
                                    label
                                    :color="c.completeness?.[k.key] ? 'success' : 'default'"
                                    :variant="c.completeness?.[k.key] ? 'tonal' : 'outlined'"
                                    :title="`${k.title}: ${c.completeness?.[k.key] ? tr('sí') : tr('falta')}`"
                                >
                                    {{ k.label }}
                                </v-chip>
                            </div>
                            <v-btn
                                :icon="c.id === principalId ? 'mdi-star' : 'mdi-star-outline'"
                                :color="c.id === principalId ? 'primary' : undefined"
                                variant="text"
                                size="small"
                                title="Usar como consulta principal"
                                @click.stop="makePrincipal(c.id)"
                            />
                        </template>
                    </v-list-item>
                </v-list>
                <v-btn
                    v-if="consultations.length > VISIBLE"
                    variant="text"
                    size="small"
                    class="mt-1"
                    :prepend-icon="showAll ? 'mdi-chevron-up' : 'mdi-chevron-down'"
                    @click="showAll = !showAll"
                >
                    {{ showAll ? 'Ver solo las últimas 10' : `Ver anteriores (${consultations.length - VISIBLE})` }}
                </v-btn>
                <v-alert v-if="!consultations.length" type="info" variant="tonal" density="compact">
                    Este paciente aún no tiene consultas. Registra una antes de generar el informe.
                </v-alert>

                <div class="text-subtitle-1 font-weight-medium mt-6 mb-2">2. Padecimiento y codificación</div>
                <v-row dense>
                    <v-col cols="12" sm="6">
                        <v-text-field
                            v-model="onsetDate"
                            type="date"
                            label="Fecha de inicio del padecimiento"
                            variant="outlined"
                            density="comfortable"
                            prepend-inner-icon="mdi-calendar-start"
                            hint="La revisan todas las aseguradoras. Si la dejas vacía, Opus la propone y te la muestra."
                            persistent-hint
                            clearable
                        />
                    </v-col>
                    <v-col cols="12" sm="6">
                        <div class="text-caption text-medium-emphasis mb-1">Códigos de diagnóstico</div>
                        <v-btn-toggle v-model="codePreference" mandatory density="comfortable" color="primary" variant="outlined" divided rounded="lg">
                            <v-btn v-for="o in codeOptions" :key="o.value" :value="o.value" size="small">{{ o.title }}</v-btn>
                        </v-btn-toggle>
                    </v-col>
                </v-row>

                <div class="text-subtitle-1 font-weight-medium mt-6 mb-1">3. Aseguradora</div>
                <div v-if="activeInsurance" class="text-caption text-medium-emphasis mb-2">
                    Póliza activa del paciente: {{ activeInsurance.insurance_company }}{{ activeInsurance.policy_number ? ` · ${activeInsurance.policy_number}` : '' }}
                </div>
                <v-chip-group v-model="aseguradora" column selected-class="bg-primary">
                    <v-chip
                        v-for="a in aseguradoras"
                        :key="a.key"
                        :value="a.key"
                        :disabled="a.status === 'pending'"
                        variant="outlined"
                        filter
                    >
                        {{ a.name }}
                    </v-chip>
                </v-chip-group>

                <div class="mt-4 d-flex flex-column ga-2">
                    <v-alert v-for="(w, i) in warnings" :key="i" :type="w.type" variant="tonal" density="compact">{{ w.text }}</v-alert>
                    <v-alert v-if="error" type="error" variant="tonal" density="compact">{{ error }}</v-alert>
                </div>
            </v-card-text>

            <!-- Paso 2: generando -->
            <v-card-text v-else-if="step === 'generating'" class="py-12 text-center">
                <v-progress-circular indeterminate color="primary" size="56" class="mb-6" />
                <div class="text-h6 mb-2">Opus está preparando el informe</div>
                <div class="text-body-2 text-medium-emphasis">
                    Leyendo {{ selected.length }} {{ selected.length === 1 ? 'consulta' : 'consultas' }} y llenando el formato de {{ aseguradoraName }}.
                    Puede tardar hasta 2 minutos.
                </div>
            </v-card-text>

            <!-- Paso 3: resultado -->
            <v-card-text v-else-if="step === 'result' && result" class="pa-4 pa-sm-6">
                <v-alert type="success" variant="tonal" class="mb-4">
                    Informe de {{ result.aseguradora }} listo: {{ result.fields_filled }} de {{ result.fields_total }} campos llenos.
                    Revísalo antes de firmarlo y entregarlo.
                </v-alert>

                <div v-if="result.diagnosticos?.length" class="mb-4">
                    <div class="text-subtitle-2 font-weight-bold mb-2">Diagnósticos y códigos</div>
                    <v-table density="compact">
                        <thead>
                            <tr><th>Diagnóstico</th><th>CIE-10</th><th>CIE-11</th><th /></tr>
                        </thead>
                        <tbody>
                            <tr v-for="(d, i) in result.diagnosticos" :key="i">
                                <td>{{ d.descripcion }}</td>
                                <td :title="d.cie10_descripcion_oficial">{{ d.cie10 || '—' }}</td>
                                <td :title="d.cie11_descripcion_oficial">{{ d.cie11 || '—' }}</td>
                                <td>
                                    <v-chip v-if="d.origen === 'sugerido'" size="x-small" color="warning" variant="tonal">Sugerido: verifica</v-chip>
                                </td>
                            </tr>
                        </tbody>
                    </v-table>
                </div>

                <v-alert v-if="result.fecha_inicio_padecimiento && !onsetDate" type="info" variant="tonal" density="compact" class="mb-3">
                    Opus propuso como inicio del padecimiento: <strong>{{ result.fecha_inicio_padecimiento }}</strong>. Confírmalo en el PDF.
                </v-alert>

                <div v-if="result.faltantes?.length" class="mb-3">
                    <div class="text-subtitle-2 font-weight-bold mb-1">Datos que el formato pide y no están en el expediente</div>
                    <v-chip v-for="(f, i) in result.faltantes" :key="i" size="small" variant="outlined" class="mr-1 mb-1">{{ f }}</v-chip>
                </div>

                <v-alert v-for="(a, i) in result.advertencias" :key="`a${i}`" type="warning" variant="tonal" density="compact" class="mb-2">
                    {{ a }}
                </v-alert>
            </v-card-text>

            <v-divider />

            <v-card-actions class="pa-4">
                <v-spacer />
                <template v-if="step === 'result'">
                    <v-btn variant="text" @click="step = 'select'">Generar otro</v-btn>
                    <v-btn color="primary" variant="flat" prepend-icon="mdi-download" @click="download">Descargar PDF</v-btn>
                </template>
                <template v-else>
                    <v-btn variant="text" :disabled="step === 'generating'" @click="open = false">Cancelar</v-btn>
                    <v-btn
                        color="primary"
                        variant="flat"
                        prepend-icon="mdi-robot-outline"
                        :loading="step === 'generating'"
                        :disabled="!canGenerate"
                        @click="generate"
                    >
                        Generar con IA
                    </v-btn>
                </template>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
