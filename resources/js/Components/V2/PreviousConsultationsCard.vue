<script setup>
import { ref, computed, watch } from 'vue';
import axios from 'axios';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

// Consultas anteriores de la paciente sin salir de la consulta abierta: fecha, peso y T/A en la
// lista; la nota completa en un diálogo (comentario de una médica usuaria, 2026-10-20).
const props = defineProps({
    patientId: { type: [Number, String], required: true },
    excludeId: { type: [Number, String], default: null },
});

const items = ref([]);
const loading = ref(false);
const failed = ref(false);
const showAll = ref(false);

const visible = computed(() => (showAll.value ? items.value : items.value.slice(0, 5)));

async function load() {
    if (!props.patientId) return;
    loading.value = true;
    failed.value = false;
    try {
        const { data } = await axios.get(route('clinical.patients.consultations.recent', props.patientId), {
            params: props.excludeId ? { exclude: props.excludeId } : {},
        });
        items.value = data.consultations || [];
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
watch(() => [props.patientId, props.excludeId], load, { immediate: true });

const dialog = ref(false);
const detail = ref(null);
const detailLoading = ref(false);

async function open(item) {
    dialog.value = true;
    detail.value = null;
    detailLoading.value = true;
    try {
        const { data } = await axios.get(route('clinical.patients.consultations.quick-view', [props.patientId, item.id]));
        detail.value = data.consultation;
    } catch {
        detail.value = { error: true };
    } finally {
        detailLoading.value = false;
    }
}

// consulted_at es hora de pared (sin zona): se muestra tal cual.
function fmtDate(v, withTime = false) {
    const m = String(v || '').match(/^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}):(\d{2}))?/);
    if (!m) return '—';
    const months = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    const date = `${+m[3]} ${months[+m[2] - 1]} ${m[1]}`;
    return withTime && m[4] ? `${date}, ${m[4]}:${m[5]}` : date;
}

const num = (v) => (v === null || v === undefined || v === '' ? null : +v);
function vitalsLine(c) {
    const parts = [];
    if (num(c.weight_kg)) parts.push(`${num(c.weight_kg)} kg`);
    if (num(c.bp_systolic) && num(c.bp_diastolic)) parts.push(tr`T/A ${num(c.bp_systolic)}/${num(c.bp_diastolic)}`);
    return parts.join(' · ');
}

const vitalRows = computed(() => {
    const c = detail.value;
    if (!c || c.error) return [];
    return [
        [tr('Peso'), num(c.weight_kg) && `${num(c.weight_kg)} kg`],
        ['Talla', num(c.height_m) && `${num(c.height_m)} m`],
        [tr('IMC'), num(c.bmi)],
        [tr('T/A'), num(c.bp_systolic) && num(c.bp_diastolic) && `${num(c.bp_systolic)}/${num(c.bp_diastolic)}`],
        [tr('FC'), num(c.pulse)],
        [tr('FR'), num(c.respiratory_rate)],
        [tr('Temp'), num(c.temperature_c) && `${num(c.temperature_c)} °C`],
        [tr('SatO₂'), num(c.oxygen_saturation) && `${num(c.oxygen_saturation)} %`],
        [tr('Glucosa'), num(c.glucose_mg_dl) && `${num(c.glucose_mg_dl)} mg/dL`],
    ].filter(([, v]) => v);
});
</script>

<template>
    <v-card variant="outlined" rounded="xl" class="pa-3" data-test="previous-consultations">
        <p class="text-subtitle-2 font-weight-medium mb-2">
            <v-icon size="small" class="mr-1">mdi-history</v-icon>
            Consultas anteriores
        </p>

        <div v-if="loading" class="d-flex flex-column ga-2">
            <v-skeleton-loader v-for="i in 3" :key="i" type="list-item-two-line" />
        </div>
        <p v-else-if="failed" class="text-body-2 text-medium-emphasis mb-0">
            No se pudieron cargar. <a href="#" @click.prevent="load">Reintentar</a>
        </p>
        <p v-else-if="!items.length" class="text-body-2 text-medium-emphasis mb-0">Sin consultas anteriores.</p>

        <v-list v-else density="compact" class="pa-0 bg-transparent">
            <v-list-item v-for="c in visible" :key="c.id" class="px-1" rounded="lg" @click="open(c)">
                <v-list-item-title class="text-body-2 font-weight-medium">{{ fmtDate(c.consulted_at) }}</v-list-item-title>
                <v-list-item-subtitle class="text-caption">
                    <span v-if="vitalsLine(c)">{{ vitalsLine(c) }}</span>
                    <span v-if="vitalsLine(c) && c.reason"> · </span>
                    <span>{{ c.reason }}</span>
                </v-list-item-subtitle>
                <template #append>
                    <v-icon icon="mdi-eye-outline" size="18" class="text-medium-emphasis" />
                </template>
            </v-list-item>
        </v-list>
        <v-btn v-if="items.length > 5" variant="text" size="small" class="mt-1" @click="showAll = !showAll">
            {{ showAll ? 'Ver menos' : `Ver las ${items.length}` }}
        </v-btn>
    </v-card>

    <v-dialog v-model="dialog" max-width="760" scrollable>
        <v-card rounded="xl">
            <v-card-title class="d-flex align-center pa-4">
                <div>
                    <div class="text-h6">Consulta del {{ detail && !detail.error ? fmtDate(detail.consulted_at, true) : '…' }}</div>
                    <div v-if="detail?.doctor" class="text-caption text-medium-emphasis">{{ detail.doctor }}</div>
                </div>
                <v-spacer />
                <v-btn icon="mdi-close" variant="text" aria-label="Cerrar" @click="dialog = false" />
            </v-card-title>
            <v-divider />
            <v-card-text class="pa-4">
                <v-skeleton-loader v-if="detailLoading" type="article, list-item-three-line" />
                <p v-else-if="detail?.error" class="text-body-2">No se pudo abrir la consulta.</p>
                <div v-else-if="detail" class="d-flex flex-column ga-4">
                    <div v-if="vitalRows.length" class="d-flex flex-wrap ga-2">
                        <v-chip v-for="[label, value] in vitalRows" :key="label" variant="tonal" size="small">
                            <strong class="mr-1">{{ label }}</strong> {{ value }}
                        </v-chip>
                    </div>

                    <div v-for="(text, label) in detail.notes" :key="label">
                        <div class="text-overline text-medium-emphasis">{{ label }}</div>
                        <div class="text-body-2" style="white-space: pre-wrap;">{{ text }}</div>
                    </div>

                    <div v-if="detail.diagnoses?.length">
                        <div class="text-overline text-medium-emphasis">Diagnósticos</div>
                        <div v-for="(d, i) in detail.diagnoses" :key="i" class="text-body-2">
                            <v-chip v-if="d.code" size="x-small" variant="tonal" color="primary" class="mr-1">{{ d.code }}</v-chip>
                            {{ d.description }}<span v-if="d.is_primary" class="text-caption text-medium-emphasis"> (principal)</span>
                        </div>
                    </div>

                    <div v-if="detail.prescriptions?.length">
                        <div class="text-overline text-medium-emphasis">Receta</div>
                        <div v-for="(p, i) in detail.prescriptions" :key="i" class="text-body-2 mb-1">
                            <strong>{{ p.medication }}</strong>
                            <span v-if="p.indication"> — {{ p.indication }}</span>
                            <div v-if="p.notes" class="text-caption text-medium-emphasis">{{ p.notes }}</div>
                        </div>
                    </div>

                    <div v-if="detail.specialty?.length">
                        <div class="text-overline text-medium-emphasis">Ginecología / especialidad</div>
                        <v-table density="compact">
                            <tbody>
                                <tr v-for="(r, i) in detail.specialty" :key="i">
                                    <td class="text-caption text-medium-emphasis" style="width: 45%;">{{ r.label }}</td>
                                    <td class="text-body-2" style="white-space: pre-wrap;">{{ r.value }}</td>
                                </tr>
                            </tbody>
                        </v-table>
                    </div>
                </div>
            </v-card-text>
        </v-card>
    </v-dialog>
</template>
