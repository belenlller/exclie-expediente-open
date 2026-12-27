<script setup>
import { computed } from 'vue';
import { useLocale } from '@/composables/useLocale';

const { tr, trEn } = useLocale();

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
    patient: { type: Object, default: null },
    specialtyData: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);

const vdata = computed({
    get: () => props.modelValue ?? {},
    set: (v) => emit('update:modelValue', v),
});

function update(section, key, value) {
    const current = { ...vdata.value };
    current[section] = { ...(current[section] ?? {}), [key]: value };
    vdata.value = current;
}

function get(section, key, fallback = null) {
    return vdata.value?.[section]?.[key] ?? fallback;
}

// Body Map markers
const markers = computed(() => vdata.value?.body_map?.markers ?? []);

function addMarker() {
    const current = [...markers.value, { x: 0.5, y: 0.5, label: '', tipo: 'dolor', eva: 0, notas: '' }];
    vdata.value = { ...vdata.value, body_map: { ...(vdata.value?.body_map ?? {}), markers: current } };
}

function removeMarker(index) {
    const current = [...markers.value];
    current.splice(index, 1);
    vdata.value = { ...vdata.value, body_map: { ...(vdata.value?.body_map ?? {}), markers: current } };
}

function updateMarker(index, field, value) {
    const current = [...markers.value];
    current[index] = { ...current[index], [field]: value };
    vdata.value = { ...vdata.value, body_map: { ...(vdata.value?.body_map ?? {}), markers: current } };
}

// Imagenolog&iacute;a refs
const imagenRefs = computed(() => vdata.value?.imagenologia_refs ?? []);

function addImagenRef() {
    const current = [...imagenRefs.value, { tipo: 'rx', region: '', hallazgos: '', fecha: new Date().toISOString().slice(0, 10) }];
    vdata.value = { ...vdata.value, imagenologia_refs: current };
}

function removeImagenRef(index) {
    const current = [...imagenRefs.value];
    current.splice(index, 1);
    vdata.value = { ...vdata.value, imagenologia_refs: current };
}

function updateImagenRef(index, field, value) {
    const current = [...imagenRefs.value];
    current[index] = { ...current[index], [field]: value };
    vdata.value = { ...vdata.value, imagenologia_refs: current };
}

const vistaOptions = [
    { title: trEn('anatomia')('Anterior'), value: 'anterior' },
    { title: trEn('anatomia')('Posterior'), value: 'posterior' },
    { title: tr('Lateral derecho'), value: 'lateral_d' },
    { title: tr('Lateral izquierdo'), value: 'lateral_i' },
];

const tipoMarkerOptions = [
    { title: tr('Dolor'), value: 'dolor' },
    { title: tr('Edema'), value: 'edema' },
    { title: tr('Deformidad'), value: 'deformidad' },
    { title: tr('Equimosis'), value: 'equimosis' },
    { title: tr('Herida'), value: 'herida' },
    { title: tr('Otro'), value: 'otro' },
];

const tipoImagenOptions = [
    { title: tr('Rx'), value: 'rx' },
    { title: tr('TAC'), value: 'tac' },
    { title: tr('RM'), value: 'rm' },
    { title: tr('Eco'), value: 'eco' },
    { title: tr('Gammagraf\u00eda'), value: 'gammagrafia' },
];
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <!-- Body Map -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-2">
                <v-icon size="small" class="mr-1" color="orange">mdi-human</v-icon>
                Body Map &mdash; Marcadores de Dolor
            </div>
            <v-select
                :model-value="get('body_map', 'vista', 'anterior')"
                @update:model-value="update('body_map', 'vista', $event)"
                :items="vistaOptions"
                label="Vista"
                variant="outlined"
                density="compact"
                hide-details="auto"
                style="max-width: 250px;"
                class="mb-3"
            />

            <v-alert type="info" variant="tonal" density="compact" class="mb-3">
                El body map interactivo (con click en silueta SVG) se implementar&aacute; en fase posterior.
                Por ahora, registra los puntos manualmente.
            </v-alert>

            <div v-for="(m, i) in markers" :key="i" class="mb-2">
                <v-row dense align="center">
                    <v-col cols="12" sm="3">
                        <v-text-field
                            :model-value="m.label"
                            @update:model-value="updateMarker(i, 'label', $event)"
                            :label="i === 0 ? 'Etiqueta' : ''"
                            placeholder="Ej: Dolor principal"
                            variant="outlined"
                            density="compact"
                            hide-details
                        />
                    </v-col>
                    <v-col cols="6" sm="2">
                        <v-select
                            :model-value="m.tipo"
                            @update:model-value="updateMarker(i, 'tipo', $event)"
                            :items="tipoMarkerOptions"
                            :label="i === 0 ? 'Tipo' : ''"
                            variant="outlined"
                            density="compact"
                            hide-details
                        />
                    </v-col>
                    <v-col cols="6" sm="2">
                        <v-text-field
                            :model-value="m.eva"
                            @update:model-value="updateMarker(i, 'eva', +$event)"
                            :label="i === 0 ? 'EVA' : ''"
                            type="number"
                            min="0"
                            max="10"
                            variant="outlined"
                            density="compact"
                            hide-details
                        />
                    </v-col>
                    <v-col cols="12" sm="4">
                        <v-text-field
                            :model-value="m.notas"
                            @update:model-value="updateMarker(i, 'notas', $event)"
                            :label="i === 0 ? 'Notas' : ''"
                            variant="outlined"
                            density="compact"
                            hide-details
                        />
                    </v-col>
                    <v-col cols="12" sm="1" class="d-flex justify-end">
                        <v-btn icon="mdi-close" variant="text" color="error" size="small" @click="removeMarker(i)" />
                    </v-col>
                </v-row>
            </div>
            <v-btn variant="text" color="primary" prepend-icon="mdi-plus" size="small" @click="addMarker">
                Agregar marcador
            </v-btn>
        </div>

        <v-divider />

        <!-- Imagenolog&iacute;a -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="blue">mdi-radiology-box-outline</v-icon>
                Referencias de Imagenolog&iacute;a
            </div>
            <div v-for="(ref_, i) in imagenRefs" :key="i" class="mb-2">
                <v-row dense align="center">
                    <v-col cols="6" sm="2">
                        <v-select
                            :model-value="ref_.tipo"
                            @update:model-value="updateImagenRef(i, 'tipo', $event)"
                            :items="tipoImagenOptions"
                            :label="i === 0 ? 'Tipo' : ''"
                            variant="outlined"
                            density="compact"
                            hide-details
                        />
                    </v-col>
                    <v-col cols="6" sm="3">
                        <v-text-field
                            :model-value="ref_.region"
                            @update:model-value="updateImagenRef(i, 'region', $event)"
                            :label="i === 0 ? 'Regi\u00f3n' : ''"
                            placeholder="Ej: F&eacute;mur AP/Lat"
                            variant="outlined"
                            density="compact"
                            hide-details
                        />
                    </v-col>
                    <v-col cols="12" sm="3">
                        <v-text-field
                            :model-value="ref_.hallazgos"
                            @update:model-value="updateImagenRef(i, 'hallazgos', $event)"
                            :label="i === 0 ? 'Hallazgos' : ''"
                            variant="outlined"
                            density="compact"
                            hide-details
                        />
                    </v-col>
                    <v-col cols="6" sm="3">
                        <v-text-field
                            :model-value="ref_.fecha"
                            @update:model-value="updateImagenRef(i, 'fecha', $event)"
                            :label="i === 0 ? 'Fecha' : ''"
                            type="date"
                            variant="outlined"
                            density="compact"
                            hide-details
                        />
                    </v-col>
                    <v-col cols="6" sm="1" class="d-flex justify-end">
                        <v-btn icon="mdi-close" variant="text" color="error" size="small" @click="removeImagenRef(i)" />
                    </v-col>
                </v-row>
            </div>
            <v-btn variant="text" color="primary" prepend-icon="mdi-plus" size="small" @click="addImagenRef">
                Agregar estudio de imagen
            </v-btn>
        </div>
    </div>
</template>
