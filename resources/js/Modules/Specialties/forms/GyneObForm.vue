<script setup>
import { computed, watch, onMounted } from 'vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
    patient: { type: Object, default: null },
    lastObstetricFum: { type: String, default: null },
});
const emit = defineEmits(['update:modelValue']);

const data = computed({
    get: () => props.modelValue ?? {},
    set: (v) => emit('update:modelValue', v),
});

// Helper to update nested keys
function update(section, key, value) {
    const current = { ...data.value };
    current[section] = { ...(current[section] ?? {}), [key]: value };
    data.value = current;
}

function get(section, key, fallback = null) {
    return data.value?.[section]?.[key] ?? fallback;
}

// Auto-fill FUM from previous consultation
onMounted(() => {
    if (props.lastObstetricFum && !get('ago', 'fum')) {
        update('ago', 'fum', props.lastObstetricFum);
    }
});

// Compute SDG and FPP from FUM
const sdgDays = computed(() => {
    const fum = get('ago', 'fum');
    if (!fum) return null;
    const diff = Date.now() - new Date(fum).getTime();
    const totalDays = Math.floor(diff / (24 * 60 * 60 * 1000));
    return totalDays >= 0 && totalDays <= 315 ? totalDays : null;
});

const sdg = computed(() => {
    if (sdgDays.value === null) return null;
    return Math.floor(sdgDays.value / 7);
});

const sdgLabel = computed(() => {
    if (sdgDays.value === null) return null;
    const weeks = Math.floor(sdgDays.value / 7);
    const days = sdgDays.value % 7;
    return `${weeks}.${days}`;
});

const fpp = computed(() => {
    const fum = get('ago', 'fum');
    if (!fum) return null;
    const d = new Date(fum);
    d.setDate(d.getDate() + 280);
    return d.toISOString().slice(0, 10);
});

const trimester = computed(() => {
    if (!sdg.value) return null;
    if (sdg.value <= 13) return 1;
    if (sdg.value <= 27) return 2;
    return 3;
});

// Sync computed OB data back to model
watch([sdg, fpp, trimester], ([s, f, t]) => {
    if (get('ago', 'fum')) {
        const current = { ...data.value };
        current.ob = {
            ...(current.ob ?? {}),
            sdg: s,
            fpp: f,
            trimestre: t,
        };
        data.value = current;
    }
});

const mpfOptions = [
    { title: tr('Ninguno'), value: '' },
    { title: tr('DIU'), value: 'DIU' },
    { title: tr('Implante'), value: 'Implante' },
    { title: tr('OTB'), value: 'OTB' },
    { title: tr('Hormonal oral'), value: 'Hormonal oral' },
    { title: tr('Hormonal inyectable'), value: 'Hormonal inyectable' },
    { title: tr('Preservativo'), value: 'Preservativo' },
    { title: tr('Otro'), value: 'Otro' },
];

const ciclosOptions = [
    { title: tr('S\u00ed'), value: true },
    { title: tr('No'), value: false },
];
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <!-- Antecedentes Ginecobst&eacute;tricos -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="pink">mdi-gender-female</v-icon>
                Antecedentes Ginecobst&eacute;tricos
            </div>
            <v-row dense>
                <v-col cols="12" sm="6" md="3">
                    <v-text-field
                        :model-value="get('ago', 'fum', '')"
                        @update:model-value="update('ago', 'fum', $event)"
                        label="FUM"
                        type="date"
                        variant="outlined"
                        density="compact"
                        :hint="lastObstetricFum ? 'Pre-llenado de consulta previa' : ''"
                        persistent-hint
                    />
                </v-col>
                <v-col cols="6" sm="3" md="3">
                    <v-text-field
                        :model-value="get('ago', 'menarca', '')"
                        @update:model-value="update('ago', 'menarca', +$event)"
                        label="Menarca (edad)"
                        type="number"
                        min="8"
                        max="20"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3" md="3">
                    <v-text-field
                        :model-value="get('ago', 'ivsa', '')"
                        @update:model-value="update('ago', 'ivsa', +$event)"
                        label="IVSA (edad)"
                        type="number"
                        min="0"
                        max="99"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="12" sm="6" md="3">
                    <v-select
                        :model-value="get('ago', 'mpf', '')"
                        @update:model-value="update('ago', 'mpf', $event)"
                        :items="mpfOptions"
                        label="MPF"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
            </v-row>

            <v-row dense class="mt-1">
                <v-col cols="6" sm="3">
                    <v-select
                        :model-value="get('ago', 'ciclos_regulares', '')"
                        @update:model-value="update('ago', 'ciclos_regulares', $event)"
                        :items="ciclosOptions"
                        label="Ciclos regulares"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('ago', 'duracion_ciclo', '')"
                        @update:model-value="update('ago', 'duracion_ciclo', +$event)"
                        label="Duraci&oacute;n ciclo (d&iacute;as)"
                        type="number"
                        min="20"
                        max="45"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('ago', 'dias_sangrado', '')"
                        @update:model-value="update('ago', 'dias_sangrado', +$event)"
                        label="D&iacute;as sangrado"
                        type="number"
                        min="1"
                        max="15"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('ago', 'pap_reciente', '')"
                        @update:model-value="update('ago', 'pap_reciente', $event)"
                        label="PAP reciente"
                        type="date"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
            </v-row>
        </div>

        <v-divider />

        <!-- Obst&eacute;tricos -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="purple">mdi-baby-carriage</v-icon>
                Datos Obst&eacute;tricos (G, P, C, A)
            </div>
            <v-row dense>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('ob', 'gestas', '')"
                        @update:model-value="update('ob', 'gestas', +$event)"
                        label="Gestas (G)"
                        type="number"
                        min="0"
                        max="20"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('ob', 'paras', '')"
                        @update:model-value="update('ob', 'paras', +$event)"
                        label="Partos (P)"
                        type="number"
                        min="0"
                        max="20"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('ob', 'cesareas', '')"
                        @update:model-value="update('ob', 'cesareas', +$event)"
                        label="Ces&aacute;reas (C)"
                        type="number"
                        min="0"
                        max="10"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('ob', 'abortos', '')"
                        @update:model-value="update('ob', 'abortos', +$event)"
                        label="Abortos (A)"
                        type="number"
                        min="0"
                        max="10"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
            </v-row>

            <v-checkbox
                :model-value="get('ob', 'embarazo_actual', false)"
                @update:model-value="update('ob', 'embarazo_actual', $event)"
                label="Embarazo actual"
                density="compact"
                hide-details
                color="primary"
                class="mt-2"
            />
        </div>

        <!-- C&aacute;lculos autom&aacute;ticos (si hay FUM) -->
        <v-alert v-if="sdg !== null" type="info" variant="tonal" density="compact" class="mt-2">
            <div class="text-subtitle-2 font-weight-medium mb-2">
                C&aacute;lculo Prenatal (autom&aacute;tico desde FUM)
            </div>
            <v-row dense>
                <v-col cols="4" class="text-center">
                    <div class="text-h5 font-weight-bold">{{ sdgLabel }}</div>
                    <div class="text-caption">SDG (sem.d&iacute;as)</div>
                </v-col>
                <v-col cols="4" class="text-center">
                    <div class="text-h6 font-weight-bold">{{ fpp }}</div>
                    <div class="text-caption">FPP</div>
                </v-col>
                <v-col cols="4" class="text-center">
                    <div class="text-h5 font-weight-bold">{{ trimester }}&deg;</div>
                    <div class="text-caption">Trimestre</div>
                </v-col>
            </v-row>
        </v-alert>

        <v-divider />

        <!-- Notas -->
        <v-textarea
            :model-value="get('root', 'notas_gine', '')"
            @update:model-value="update('root', 'notas_gine', $event)"
            label="Notas ginecol&oacute;gicas adicionales"
            variant="outlined"
            density="compact"
            hide-details="auto"
            rows="3"
            auto-grow
            placeholder="Observaciones adicionales..."
        />
    </div>
</template>
