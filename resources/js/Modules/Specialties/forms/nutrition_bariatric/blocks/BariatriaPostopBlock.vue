<script setup>
import { useBlockModel } from './useBlockModel.js';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);
const { get, set, getDeep, setDeep, toNumber } = useBlockModel(props, emit);

const tipoCirugiaOptions = [
    { title: tr('Manga'), value: 'manga' },
    { title: tr('Bypass'), value: 'bypass' },
    { title: tr('Banda'), value: 'banda' },
    { title: tr('Otros'), value: 'otros' },
];

const sintomas = [
    { key: 'dumping', label: tr('Dumping') },
    { key: 'reflujo', label: tr('Reflujo') },
    { key: 'vomito', label: tr('Vómito') },
    { key: 'intolerancias', label: tr('Intolerancias') },
    { key: 'estrenimiento', label: tr('Estreñimiento') },
    { key: 'diarrea', label: tr('Diarrea') },
];

const suplItems = [
    { key: 'multivitaminico', label: tr('Multivitamínico') },
    { key: 'calcio_vitd', label: tr('Calcio/Vit D') },
    { key: 'b12', label: tr('B12') },
    { key: 'hierro', label: tr('Hierro') },
];
</script>

<template>
    <div>
        <v-checkbox
            :model-value="!!get('has_surgery', false)"
            @update:model-value="set('has_surgery', $event)"
            label="Antecedente de cirugía bariátrica"
            density="compact"
            hide-details
            color="primary"
        />

        <div v-if="get('has_surgery', false)" class="mt-3 d-flex flex-column ga-3">
            <v-row dense>
                <v-col cols="6" sm="3">
                    <v-select
                        :model-value="get('tipo_cirugia', '')"
                        @update:model-value="set('tipo_cirugia', $event)"
                        :items="tipoCirugiaOptions"
                        label="Tipo cirugía"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('fecha_cirugia', '')"
                        @update:model-value="set('fecha_cirugia', $event)"
                        label="Fecha cirugía"
                        type="date"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('peso_preop_kg', '')"
                        @update:model-value="set('peso_preop_kg', toNumber($event))"
                        label="Peso preop (kg)"
                        type="number"
                        step="0.1"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('peso_actual_kg', '')"
                        @update:model-value="set('peso_actual_kg', toNumber($event))"
                        label="Peso actual (kg)"
                        type="number"
                        step="0.1"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('exceso_peso_perdido_pct', '')"
                        label="% exceso peso perdido"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        readonly
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('proteina_estim_g_dia', '')"
                        @update:model-value="set('proteina_estim_g_dia', toNumber($event))"
                        label="Proteína estim. (g/día)"
                        type="number"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('hidratacion_l_dia', '')"
                        @update:model-value="set('hidratacion_l_dia', toNumber($event))"
                        label="Hidratación (L/día)"
                        type="number"
                        step="0.1"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
            </v-row>

            <v-card variant="outlined" class="pa-3">
                <div class="text-caption font-weight-bold mb-2">Síntomas</div>
                <v-row dense>
                    <v-col v-for="s in sintomas" :key="s.key" cols="6" sm="4">
                        <v-checkbox
                            :model-value="!!getDeep('sintomas', s.key, false)"
                            @update:model-value="setDeep('sintomas', s.key, $event)"
                            :label="s.label"
                            density="compact"
                            hide-details
                            color="primary"
                        />
                    </v-col>
                </v-row>
            </v-card>

            <v-card variant="outlined" class="pa-3">
                <div class="text-caption font-weight-bold mb-2">Suplementación postop</div>
                <v-row dense>
                    <v-col v-for="s in suplItems" :key="s.key" cols="6" sm="3">
                        <v-checkbox
                            :model-value="!!getDeep('suplementacion', s.key, false)"
                            @update:model-value="setDeep('suplementacion', s.key, $event)"
                            :label="s.label"
                            density="compact"
                            hide-details
                            color="primary"
                        />
                    </v-col>
                </v-row>
                <v-textarea
                    :model-value="getDeep('suplementacion', 'notas', '')"
                    @update:model-value="setDeep('suplementacion', 'notas', $event)"
                    label="Notas suplementación"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                    rows="2"
                    auto-grow
                    placeholder="Dosis, adherencia, efectos..."
                    class="mt-2"
                />
            </v-card>

            <v-textarea
                :model-value="get('alertas', '')"
                @update:model-value="set('alertas', $event)"
                label="Alertas"
                variant="outlined"
                density="compact"
                hide-details="auto"
                rows="2"
                auto-grow
            />
        </div>
    </div>
</template>
