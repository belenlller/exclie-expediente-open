<script setup>
import { computed } from 'vue';
import { useBlockModel } from './useBlockModel.js';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
    ahf: { type: Object, default: () => ({}) },
    app: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);
const { getDeep, setDeep } = useBlockModel(props, emit);

const glp1Items = [
    { key: 'embarazo_lactancia', label: tr('Embarazo / Lactancia') },
    { key: 'carcinoma_medular_men2', label: tr('Carcinoma medular tiroides / MEN2'), crossAhf: 'carcinoma_medular_men2' },
    { key: 'pancreatitis_previa', label: tr('Pancreatitis previa'), crossApp: 'pancreatitis' },
    { key: 'colelitiasis_sintomatica', label: tr('Colelitiasis sintomática'), crossApp: 'colelitiasis' },
    { key: 'gastroparesia_vomito', label: tr('Gastroparesia / Vómito persistente') },
    { key: 'erc_avanzada_deshidratacion', label: tr('ERC avanzada / Deshidratación'), crossApp: 'erc' },
    { key: 'retinopatia_diabetica_activa', label: tr('Retinopatía diabética activa') },
];

const nbItems = [
    { key: 'convulsiones_epilepsia', label: tr('Convulsiones / Epilepsia'), crossApp: 'convulsiones_epilepsia' },
    { key: 'trastorno_alimentario_bulimia_anorexia', label: tr('Trastorno alimentario (bulimia/anorexia)') },
    { key: 'uso_cronico_opioides', label: tr('Uso crónico de opioides') },
    { key: 'hta_no_controlada', label: tr('HTA no controlada') },
    { key: 'bipolaridad_ideacion_suicida', label: tr('Bipolaridad / Ideación suicida'), crossApp: 'bipolaridad' },
    { key: 'maoi_ultimas_2_semanas', label: tr('IMAO últimas 2 semanas') },
    { key: 'embarazo_lactancia_nb', label: tr('Embarazo / Lactancia') },
];

const orlistatItems = [
    { key: 'malabsorcion_cronica', label: tr('Malabsorción crónica') },
    { key: 'colestasis', label: tr('Colestasis') },
    { key: 'intolerancia_gi_grasa', label: tr('Intolerancia GI a grasas') },
    { key: 'warfarina_anticoagulantes', label: tr('Warfarina / Anticoagulantes') },
];

const simpItems = [
    { key: 'cardiopatia_isquemica_arritmia_evc', label: tr('Cardiopatía isquémica / Arritmia / EVC') },
    { key: 'hta_no_controlada_simp', label: tr('HTA no controlada') },
    { key: 'hipertiroidismo', label: tr('Hipertiroidismo') },
    { key: 'glaucoma_angulo_cerrado', label: tr('Glaucoma de ángulo cerrado') },
    { key: 'ansiedad_severa_insomnio', label: tr('Ansiedad severa / Insomnio') },
    { key: 'embarazo_teratogenicidad', label: tr('Embarazo / Teratogenicidad') },
    { key: 'litiasis_renal_topiramato', label: tr('Litiasis renal (topiramato)'), crossApp: 'litiasis_renal' },
];

function countMarked(sub, items) {
    return items.reduce((acc, it) => acc + (getDeep(sub, it.key, false) ? 1 : 0), 0);
}

const glp1Count = computed(() => countMarked('glp1', glp1Items));
const nbCount = computed(() => countMarked('naltrexona_bupropion', nbItems));
const orlistatCount = computed(() => countMarked('orlistat', orlistatItems));
const simpCount = computed(() => countMarked('simpaticomimeticos', simpItems));

function isCrossRef(item) {
    if (item.crossAhf && props.ahf?.[item.crossAhf]) return true;
    if (item.crossApp && props.app?.[item.crossApp]) return true;
    return false;
}

const expanded = computed({
    get: () => getDeep('_ui', 'expanded', []),
    set: (v) => setDeep('_ui', 'expanded', v),
});
</script>

<template>
    <v-expansion-panels v-model="expanded" multiple variant="accordion">
        <v-expansion-panel value="glp1">
            <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                GLP-1 / GIP-GLP-1
                <v-chip v-if="glp1Count > 0" color="warning" size="x-small" variant="tonal" class="ml-2">
                    {{ glp1Count }} contraindicación(es)
                </v-chip>
            </v-expansion-panel-title>
            <v-expansion-panel-text>
                <v-alert
                    v-if="glp1Count > 0"
                    type="warning"
                    variant="tonal"
                    density="compact"
                    class="mb-3"
                >
                    ⚠️ {{ glp1Count }} contraindicación(es) detectada(s) para GLP-1 / GIP-GLP-1.
                </v-alert>
                <v-row dense>
                    <v-col v-for="it in glp1Items" :key="it.key" cols="12" sm="6">
                        <div class="d-flex align-center ga-2">
                            <v-checkbox
                                :model-value="!!getDeep('glp1', it.key, false)"
                                @update:model-value="setDeep('glp1', it.key, $event)"
                                :label="it.label"
                                density="compact"
                                hide-details
                                color="primary"
                            />
                            <v-chip
                                v-if="isCrossRef(it)"
                                color="info"
                                size="x-small"
                                variant="tonal"
                            >
                                Ya registrado en antecedentes
                            </v-chip>
                        </div>
                    </v-col>
                </v-row>
                <v-textarea
                    :model-value="getDeep('glp1', 'notas_riesgo_glp1', '')"
                    @update:model-value="setDeep('glp1', 'notas_riesgo_glp1', $event)"
                    label="Notas de riesgo / plan de vigilancia"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                    rows="2"
                    auto-grow
                    class="mt-2"
                />
            </v-expansion-panel-text>
        </v-expansion-panel>

        <v-expansion-panel value="nb">
            <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                Naltrexona / Bupropión
                <v-chip v-if="nbCount > 0" color="warning" size="x-small" variant="tonal" class="ml-2">
                    {{ nbCount }} contraindicación(es)
                </v-chip>
            </v-expansion-panel-title>
            <v-expansion-panel-text>
                <v-alert
                    v-if="nbCount > 0"
                    type="warning"
                    variant="tonal"
                    density="compact"
                    class="mb-3"
                >
                    ⚠️ {{ nbCount }} contraindicación(es) detectada(s) para Naltrexona/Bupropión.
                </v-alert>
                <v-row dense>
                    <v-col v-for="it in nbItems" :key="it.key" cols="12" sm="6">
                        <div class="d-flex align-center ga-2">
                            <v-checkbox
                                :model-value="!!getDeep('naltrexona_bupropion', it.key, false)"
                                @update:model-value="setDeep('naltrexona_bupropion', it.key, $event)"
                                :label="it.label"
                                density="compact"
                                hide-details
                                color="primary"
                            />
                            <v-chip
                                v-if="isCrossRef(it)"
                                color="info"
                                size="x-small"
                                variant="tonal"
                            >
                                Ya registrado en antecedentes
                            </v-chip>
                        </div>
                    </v-col>
                </v-row>
                <v-textarea
                    :model-value="getDeep('naltrexona_bupropion', 'notas_riesgo_nb', '')"
                    @update:model-value="setDeep('naltrexona_bupropion', 'notas_riesgo_nb', $event)"
                    label="Notas de riesgo / plan de vigilancia"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                    rows="2"
                    auto-grow
                    class="mt-2"
                />
            </v-expansion-panel-text>
        </v-expansion-panel>

        <v-expansion-panel value="orlistat">
            <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                Orlistat
                <v-chip v-if="orlistatCount > 0" color="warning" size="x-small" variant="tonal" class="ml-2">
                    {{ orlistatCount }} contraindicación(es)
                </v-chip>
            </v-expansion-panel-title>
            <v-expansion-panel-text>
                <v-alert
                    v-if="orlistatCount > 0"
                    type="warning"
                    variant="tonal"
                    density="compact"
                    class="mb-3"
                >
                    ⚠️ {{ orlistatCount }} contraindicación(es) detectada(s) para Orlistat.
                </v-alert>
                <v-row dense>
                    <v-col v-for="it in orlistatItems" :key="it.key" cols="12" sm="6">
                        <v-checkbox
                            :model-value="!!getDeep('orlistat', it.key, false)"
                            @update:model-value="setDeep('orlistat', it.key, $event)"
                            :label="it.label"
                            density="compact"
                            hide-details
                            color="primary"
                        />
                    </v-col>
                </v-row>
                <v-textarea
                    :model-value="getDeep('orlistat', 'notas_riesgo_orlistat', '')"
                    @update:model-value="setDeep('orlistat', 'notas_riesgo_orlistat', $event)"
                    label="Notas de riesgo / plan de vigilancia"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                    rows="2"
                    auto-grow
                    class="mt-2"
                />
            </v-expansion-panel-text>
        </v-expansion-panel>

        <v-expansion-panel value="simp">
            <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                Simpaticomiméticos / Combinaciones
                <v-chip v-if="simpCount > 0" color="warning" size="x-small" variant="tonal" class="ml-2">
                    {{ simpCount }} contraindicación(es)
                </v-chip>
            </v-expansion-panel-title>
            <v-expansion-panel-text>
                <v-alert
                    v-if="simpCount > 0"
                    type="warning"
                    variant="tonal"
                    density="compact"
                    class="mb-3"
                >
                    ⚠️ {{ simpCount }} contraindicación(es) detectada(s) para Simpaticomiméticos.
                </v-alert>
                <v-row dense>
                    <v-col v-for="it in simpItems" :key="it.key" cols="12" sm="6">
                        <div class="d-flex align-center ga-2">
                            <v-checkbox
                                :model-value="!!getDeep('simpaticomimeticos', it.key, false)"
                                @update:model-value="setDeep('simpaticomimeticos', it.key, $event)"
                                :label="it.label"
                                density="compact"
                                hide-details
                                color="primary"
                            />
                            <v-chip
                                v-if="isCrossRef(it)"
                                color="info"
                                size="x-small"
                                variant="tonal"
                            >
                                Ya registrado en antecedentes
                            </v-chip>
                        </div>
                    </v-col>
                </v-row>
                <v-textarea
                    :model-value="getDeep('simpaticomimeticos', 'notas_riesgo_simp', '')"
                    @update:model-value="setDeep('simpaticomimeticos', 'notas_riesgo_simp', $event)"
                    label="Notas de riesgo / plan de vigilancia"
                    variant="outlined"
                    density="compact"
                    hide-details="auto"
                    rows="2"
                    auto-grow
                    class="mt-2"
                />
            </v-expansion-panel-text>
        </v-expansion-panel>
    </v-expansion-panels>
</template>
