<script setup>
import { computed, ref } from 'vue';
import { useBlockModel } from './useBlockModel';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
    isSubsequent: { type: Boolean, default: false },
    bariatriaPostop: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);

const { data, getDeep, setDeep } = useBlockModel(props, emit);

const tab = ref('medica');

// Helpers de doble nivel: nota_evolucion.{medica|bariatrica}.{key}
function getSub(section, key, fallback = null) {
    return data.value?.[section]?.[key] ?? fallback;
}
function setSub(section, key, value) {
    const current = { ...(data.value ?? {}) };
    current[section] = { ...(current[section] ?? {}), [key]: value };
    data.value = current;
}
// Triple nivel para señales_alarma anidadas
function getDeep3(section, sub, key, fallback = null) {
    return data.value?.[section]?.[sub]?.[key] ?? fallback;
}
function setDeep3(section, sub, key, value) {
    const current = { ...(data.value ?? {}) };
    const secObj = { ...(current[section] ?? {}) };
    secObj[sub] = { ...(secObj[sub] ?? {}), [key]: value };
    current[section] = secObj;
    data.value = current;
}

// ========== TAB 1 — Médica ==========
const habitoOpciones = ['Normal', 'Estreñimiento', 'Diarrea'];
const calidadSuenoOpciones = ['Buena', 'Regular', 'Mala'];
const animoOpciones = ['Estable', 'Depresión leve', 'Ansiedad', 'Depresión moderada/severa'];
const evaluacionOpciones = ['Respuesta adecuada', 'Respuesta parcial', 'Respuesta insuficiente'];

// ========== TAB 2 — Bariátrica ==========
const fasesDietarias = ['Líquidos', 'Papilla', 'Blandos', 'Sólidos'];

const hasSurgery = computed(() => props.bariatriaPostop?.has_surgery === true);

const tiempoPostOp = computed(() => {
    const fecha = props.bariatriaPostop?.fecha_cirugia;
    if (!fecha) return '\u2014';
    const d = new Date(fecha);
    if (Number.isNaN(d.getTime())) return '\u2014';
    const hoy = new Date();
    let meses = (hoy.getFullYear() - d.getFullYear()) * 12 + (hoy.getMonth() - d.getMonth());
    if (hoy.getDate() < d.getDate()) meses -= 1;
    if (meses < 0) return '\u2014';
    if (meses < 12) return tr`${meses} meses`;
    const a = Math.floor(meses / 12);
    const m = meses % 12;
    return m === 0 ? `${a} año${a !== 1 ? 's' : ''}` : `${a} año${a !== 1 ? 's' : ''} ${m} meses`;
});

const senalesAlarmaKeys = [
    { key: 'intolerancia_vo', label: tr('Intolerancia a VO') },
    { key: 'vomito_persistente', label: tr('Vómito persistente') },
    { key: 'fiebre', label: tr('Fiebre') },
    { key: 'taquicardia', label: tr('Taquicardia') },
    { key: 'sangrado_melena', label: tr('Sangrado / melena') },
    { key: 'ictericia', label: tr('Ictericia') },
];

const algunaSenalAlarma = computed(() => {
    const sa = data.value?.bariatrica?.senales_alarma ?? {};
    return senalesAlarmaKeys.some((s) => sa?.[s.key] === true);
});
</script>

<template>
    <div>
        <v-alert
            v-if="!isSubsequent"
            type="info"
            variant="tonal"
            density="compact"
            class="mb-2"
        >
            Esta sección aparece solo en citas subsecuentes.
        </v-alert>

        <template v-else>
            <v-tabs v-model="tab" color="primary" align-tabs="start" class="mb-4">
                <v-tab value="medica">Evolución Médica</v-tab>
                <v-tab value="bariatrica">Evolución Post-Bariátrica</v-tab>
            </v-tabs>

            <v-window v-model="tab">
                <!-- ============ TAB MÉDICA ============ -->
                <v-window-item value="medica">
                    <v-card variant="outlined" class="pa-4">
                        <div class="text-subtitle-2 mb-3">Items de seguimiento</div>

                        <!-- apego_plan -->
                        <v-checkbox
                            :model-value="getSub('medica', 'apego_plan_check', false)"
                            label="Apego al plan"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('medica', 'apego_plan_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('medica', 'apego_plan_check')" class="px-6 pb-2">
                                <v-slider
                                    :model-value="getSub('medica', 'apego_plan_score', 0)"
                                    label="Apego al plan (0-10)"
                                    min="0"
                                    max="10"
                                    step="1"
                                    thumb-label="always"
                                    @update:model-value="(v) => setSub('medica', 'apego_plan_score', v)"
                                />
                            </div>
                        </v-expand-transition>

                        <!-- hambre_antojos -->
                        <v-checkbox
                            :model-value="getSub('medica', 'hambre_antojos_check', false)"
                            label="Cambios en hambre / antojos"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('medica', 'hambre_antojos_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('medica', 'hambre_antojos_check')" class="px-6 pb-2">
                                <v-textarea
                                    :model-value="getSub('medica', 'hambre_antojos_notas', '')"
                                    label="Cambios en hambre/antojos"
                                    rows="2"
                                    auto-grow
                                    variant="outlined"
                                    density="comfortable"
                                    @update:model-value="(v) => setSub('medica', 'hambre_antojos_notas', v)"
                                />
                            </div>
                        </v-expand-transition>

                        <!-- eventos_estres -->
                        <v-checkbox
                            :model-value="getSub('medica', 'eventos_estres_check', false)"
                            label="Eventos sociales / estrés"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('medica', 'eventos_estres_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('medica', 'eventos_estres_check')" class="px-6 pb-2">
                                <v-textarea
                                    :model-value="getSub('medica', 'eventos_estres_notas', '')"
                                    label="Eventos sociales/estrés"
                                    rows="2"
                                    auto-grow
                                    variant="outlined"
                                    density="comfortable"
                                    @update:model-value="(v) => setSub('medica', 'eventos_estres_notas', v)"
                                />
                            </div>
                        </v-expand-transition>

                        <!-- sueno -->
                        <v-checkbox
                            :model-value="getSub('medica', 'sueno_check', false)"
                            label="Sueño"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('medica', 'sueno_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('medica', 'sueno_check')" class="px-6 pb-2">
                                <v-row dense>
                                    <v-col cols="12" sm="6">
                                        <v-text-field
                                            :model-value="getSub('medica', 'sueno_horas', null)"
                                            label="Horas"
                                            type="number"
                                            min="0"
                                            max="24"
                                            variant="outlined"
                                            density="comfortable"
                                            @update:model-value="(v) => setSub('medica', 'sueno_horas', v)"
                                        />
                                    </v-col>
                                    <v-col cols="12" sm="6">
                                        <v-select
                                            :model-value="getSub('medica', 'sueno_calidad', null)"
                                            :items="calidadSuenoOpciones"
                                            label="Calidad"
                                            variant="outlined"
                                            density="comfortable"
                                            clearable
                                            @update:model-value="(v) => setSub('medica', 'sueno_calidad', v)"
                                        />
                                    </v-col>
                                </v-row>
                            </div>
                        </v-expand-transition>

                        <!-- habito_intestinal -->
                        <v-checkbox
                            :model-value="getSub('medica', 'habito_intestinal_check', false)"
                            label="Hábito intestinal"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('medica', 'habito_intestinal_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('medica', 'habito_intestinal_check')" class="px-6 pb-2">
                                <v-select
                                    :model-value="getSub('medica', 'habito_intestinal_valor', null)"
                                    :items="habitoOpciones"
                                    label="Hábito intestinal"
                                    variant="outlined"
                                    density="comfortable"
                                    clearable
                                    @update:model-value="(v) => setSub('medica', 'habito_intestinal_valor', v)"
                                />
                            </div>
                        </v-expand-transition>

                        <!-- reflujo_nausea -->
                        <v-checkbox
                            :model-value="getSub('medica', 'reflujo_nausea_check', false)"
                            label="Reflujo / náusea"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('medica', 'reflujo_nausea_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('medica', 'reflujo_nausea_check')" class="px-6 pb-2">
                                <v-textarea
                                    :model-value="getSub('medica', 'reflujo_nausea_notas', '')"
                                    label="Reflujo / náusea"
                                    rows="2"
                                    auto-grow
                                    variant="outlined"
                                    density="comfortable"
                                    @update:model-value="(v) => setSub('medica', 'reflujo_nausea_notas', v)"
                                />
                            </div>
                        </v-expand-transition>

                        <!-- estado_animo -->
                        <v-checkbox
                            :model-value="getSub('medica', 'estado_animo_check', false)"
                            label="Estado de ánimo"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('medica', 'estado_animo_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('medica', 'estado_animo_check')" class="px-6 pb-2">
                                <v-select
                                    :model-value="getSub('medica', 'estado_animo_valor', null)"
                                    :items="animoOpciones"
                                    label="Estado de ánimo"
                                    variant="outlined"
                                    density="comfortable"
                                    clearable
                                    @update:model-value="(v) => setSub('medica', 'estado_animo_valor', v)"
                                />
                            </div>
                        </v-expand-transition>

                        <!-- actividad_fisica -->
                        <v-checkbox
                            :model-value="getSub('medica', 'actividad_fisica_check', false)"
                            label="Actividad física"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('medica', 'actividad_fisica_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('medica', 'actividad_fisica_check')" class="px-6 pb-2">
                                <v-textarea
                                    :model-value="getSub('medica', 'actividad_fisica_notas', '')"
                                    label="Fuerza y cardio"
                                    rows="2"
                                    auto-grow
                                    variant="outlined"
                                    density="comfortable"
                                    @update:model-value="(v) => setSub('medica', 'actividad_fisica_notas', v)"
                                />
                            </div>
                        </v-expand-transition>

                        <!-- efectos_adversos -->
                        <v-checkbox
                            :model-value="getSub('medica', 'efectos_adversos_check', false)"
                            label="Efectos adversos"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('medica', 'efectos_adversos_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('medica', 'efectos_adversos_check')" class="px-6 pb-2">
                                <v-textarea
                                    :model-value="getSub('medica', 'efectos_adversos_notas', '')"
                                    label="GI / CV / neuro"
                                    rows="2"
                                    auto-grow
                                    variant="outlined"
                                    density="comfortable"
                                    @update:model-value="(v) => setSub('medica', 'efectos_adversos_notas', v)"
                                />
                            </div>
                        </v-expand-transition>

                        <!-- senales_mejoria -->
                        <v-checkbox
                            :model-value="getSub('medica', 'senales_mejoria_check', false)"
                            label="Señales de mejoría"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('medica', 'senales_mejoria_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('medica', 'senales_mejoria_check')" class="px-6 pb-2">
                                <v-textarea
                                    :model-value="getSub('medica', 'senales_mejoria_notas', '')"
                                    label="Cintura/ropa, energía, PA, glucosa"
                                    rows="2"
                                    auto-grow
                                    variant="outlined"
                                    density="comfortable"
                                    @update:model-value="(v) => setSub('medica', 'senales_mejoria_notas', v)"
                                />
                            </div>
                        </v-expand-transition>

                        <v-divider class="my-4" />

                        <!-- Sección S -->
                        <div class="text-subtitle-2 mb-2">S — Subjetivo</div>
                        <v-textarea
                            :model-value="getSub('medica', 'notas_s', '')"
                            label="Notas subjetivas"
                            rows="3"
                            auto-grow
                            variant="outlined"
                            density="comfortable"
                            @update:model-value="(v) => setSub('medica', 'notas_s', v)"
                        />

                        <!-- Sección O -->
                        <div class="text-subtitle-2 mb-2 mt-2">O — Objetivo</div>
                        <v-row dense>
                            <v-col cols="6" sm="4" md="2">
                                <v-text-field
                                    :model-value="getSub('medica', 'o_peso', null)"
                                    label="Peso (kg)"
                                    type="number"
                                    step="0.1"
                                    variant="outlined"
                                    density="comfortable"
                                    @update:model-value="(v) => setSub('medica', 'o_peso', v)"
                                />
                            </v-col>
                            <v-col cols="6" sm="4" md="2">
                                <v-text-field
                                    :model-value="getSub('medica', 'o_imc', null)"
                                    label="IMC"
                                    type="number"
                                    step="0.1"
                                    variant="outlined"
                                    density="comfortable"
                                    @update:model-value="(v) => setSub('medica', 'o_imc', v)"
                                />
                            </v-col>
                            <v-col cols="6" sm="4" md="2">
                                <v-text-field
                                    :model-value="getSub('medica', 'o_cintura', null)"
                                    label="Cintura (cm)"
                                    type="number"
                                    step="0.1"
                                    variant="outlined"
                                    density="comfortable"
                                    @update:model-value="(v) => setSub('medica', 'o_cintura', v)"
                                />
                            </v-col>
                            <v-col cols="6" sm="4" md="2">
                                <v-text-field
                                    :model-value="getSub('medica', 'o_ta', '')"
                                    label="TA"
                                    placeholder="120/80"
                                    variant="outlined"
                                    density="comfortable"
                                    @update:model-value="(v) => setSub('medica', 'o_ta', v)"
                                />
                            </v-col>
                            <v-col cols="6" sm="4" md="2">
                                <v-text-field
                                    :model-value="getSub('medica', 'o_fc', null)"
                                    label="FC (lpm)"
                                    type="number"
                                    variant="outlined"
                                    density="comfortable"
                                    @update:model-value="(v) => setSub('medica', 'o_fc', v)"
                                />
                            </v-col>
                            <v-col cols="12" md="2" class="d-flex align-center">
                                <v-checkbox
                                    :model-value="getSub('medica', 'o_composicion_corporal', false)"
                                    label="Composición corporal disponible"
                                    density="compact"
                                    hide-details
                                    @update:model-value="(v) => setSub('medica', 'o_composicion_corporal', v)"
                                />
                            </v-col>
                        </v-row>

                        <!-- Sección A -->
                        <div class="text-subtitle-2 mb-2 mt-2">A — Análisis</div>
                        <v-row dense>
                            <v-col cols="12" md="5">
                                <v-select
                                    :model-value="getSub('medica', 'a_evaluacion', null)"
                                    :items="evaluacionOpciones"
                                    label="Evaluación de respuesta"
                                    variant="outlined"
                                    density="comfortable"
                                    clearable
                                    @update:model-value="(v) => setSub('medica', 'a_evaluacion', v)"
                                />
                            </v-col>
                            <v-col cols="12" md="7">
                                <v-textarea
                                    :model-value="getSub('medica', 'a_problemas', '')"
                                    label="Problemas identificados"
                                    rows="2"
                                    auto-grow
                                    variant="outlined"
                                    density="comfortable"
                                    @update:model-value="(v) => setSub('medica', 'a_problemas', v)"
                                />
                            </v-col>
                        </v-row>

                        <!-- Sección P -->
                        <div class="text-subtitle-2 mb-2 mt-2">P — Plan</div>
                        <v-textarea
                            :model-value="getSub('medica', 'p_ajustes', '')"
                            label="Ajustes: nutrición, ejercicio, sueño, fármacos, estudios, educación"
                            rows="3"
                            auto-grow
                            variant="outlined"
                            density="comfortable"
                            @update:model-value="(v) => setSub('medica', 'p_ajustes', v)"
                        />
                        <v-text-field
                            :model-value="getSub('medica', 'p_proxima_cita', null)"
                            label="Próxima cita"
                            type="date"
                            variant="outlined"
                            density="comfortable"
                            class="mt-2"
                            @update:model-value="(v) => setSub('medica', 'p_proxima_cita', v)"
                        />
                    </v-card>
                </v-window-item>

                <!-- ============ TAB BARIÁTRICA ============ -->
                <v-window-item value="bariatrica">
                    <v-alert
                        v-if="!hasSurgery"
                        type="info"
                        variant="tonal"
                        density="compact"
                    >
                        No hay antecedente de cirugía bariátrica capturado en A9.
                    </v-alert>

                    <v-card v-else variant="outlined" class="pa-4">
                        <!-- Alerta de señal de alarma -->
                        <v-alert
                            v-if="algunaSenalAlarma"
                            type="error"
                            variant="tonal"
                            density="compact"
                            class="mb-3"
                        >
                            ⚠️ SEÑAL DE ALARMA — Evaluar urgencia
                        </v-alert>

                        <!-- Datos readonly de cirugía -->
                        <v-card variant="tonal" color="surface-variant" class="pa-3 mb-4">
                            <div class="text-caption text-medium-emphasis mb-2">Antecedente quirúrgico</div>
                            <v-row dense>
                                <v-col cols="12" sm="4">
                                    <div class="text-caption text-medium-emphasis">Tipo de cirugía</div>
                                    <div class="text-body-2 font-weight-medium">
                                        {{ bariatriaPostop?.tipo_cirugia ?? '\u2014' }}
                                    </div>
                                </v-col>
                                <v-col cols="12" sm="4">
                                    <div class="text-caption text-medium-emphasis">Fecha de cirugía</div>
                                    <div class="text-body-2 font-weight-medium">
                                        {{ bariatriaPostop?.fecha_cirugia ?? '\u2014' }}
                                    </div>
                                </v-col>
                                <v-col cols="12" sm="4">
                                    <div class="text-caption text-medium-emphasis">Tiempo post-op</div>
                                    <div class="text-body-2 font-weight-medium">{{ tiempoPostOp }}</div>
                                </v-col>
                            </v-row>
                        </v-card>

                        <div class="text-subtitle-2 mb-3">Items de seguimiento post-bariátrico</div>

                        <!-- fase_dietaria -->
                        <v-checkbox
                            :model-value="getSub('bariatrica', 'fase_dietaria_check', false)"
                            label="Fase dietaria"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('bariatrica', 'fase_dietaria_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('bariatrica', 'fase_dietaria_check')" class="px-6 pb-2">
                                <v-select
                                    :model-value="getSub('bariatrica', 'fase_dietaria_valor', null)"
                                    :items="fasesDietarias"
                                    label="Fase dietaria"
                                    variant="outlined"
                                    density="comfortable"
                                    clearable
                                    @update:model-value="(v) => setSub('bariatrica', 'fase_dietaria_valor', v)"
                                />
                            </div>
                        </v-expand-transition>

                        <!-- volumen_toma -->
                        <v-checkbox
                            :model-value="getSub('bariatrica', 'volumen_toma_check', false)"
                            label="Volumen por toma"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('bariatrica', 'volumen_toma_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('bariatrica', 'volumen_toma_check')" class="px-6 pb-2">
                                <v-text-field
                                    :model-value="getSub('bariatrica', 'volumen_toma_ml', null)"
                                    label="ml por toma"
                                    type="number"
                                    variant="outlined"
                                    density="comfortable"
                                    @update:model-value="(v) => setSub('bariatrica', 'volumen_toma_ml', v)"
                                />
                            </div>
                        </v-expand-transition>

                        <!-- proteina_dia -->
                        <v-checkbox
                            :model-value="getSub('bariatrica', 'proteina_dia_check', false)"
                            label="Proteína al día"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('bariatrica', 'proteina_dia_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('bariatrica', 'proteina_dia_check')" class="px-6 pb-2">
                                <v-row dense>
                                    <v-col cols="6">
                                        <v-text-field
                                            :model-value="getSub('bariatrica', 'proteina_g_dia', null)"
                                            label="g/día"
                                            type="number"
                                            variant="outlined"
                                            density="comfortable"
                                            @update:model-value="(v) => setSub('bariatrica', 'proteina_g_dia', v)"
                                        />
                                    </v-col>
                                    <v-col cols="6">
                                        <v-text-field
                                            :model-value="getSub('bariatrica', 'proteina_meta_g_dia', null)"
                                            label="Meta g/día"
                                            type="number"
                                            variant="outlined"
                                            density="comfortable"
                                            @update:model-value="(v) => setSub('bariatrica', 'proteina_meta_g_dia', v)"
                                        />
                                    </v-col>
                                </v-row>
                            </div>
                        </v-expand-transition>

                        <!-- liquidos_dia -->
                        <v-checkbox
                            :model-value="getSub('bariatrica', 'liquidos_dia_check', false)"
                            label="Líquidos al día"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('bariatrica', 'liquidos_dia_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('bariatrica', 'liquidos_dia_check')" class="px-6 pb-2">
                                <v-row dense>
                                    <v-col cols="6">
                                        <v-text-field
                                            :model-value="getSub('bariatrica', 'liquidos_ml_dia', null)"
                                            label="ml/día"
                                            type="number"
                                            variant="outlined"
                                            density="comfortable"
                                            @update:model-value="(v) => setSub('bariatrica', 'liquidos_ml_dia', v)"
                                        />
                                    </v-col>
                                    <v-col cols="6">
                                        <v-text-field
                                            :model-value="getSub('bariatrica', 'liquidos_meta_ml_dia', null)"
                                            label="Meta ml/día"
                                            type="number"
                                            variant="outlined"
                                            density="comfortable"
                                            @update:model-value="(v) => setSub('bariatrica', 'liquidos_meta_ml_dia', v)"
                                        />
                                    </v-col>
                                </v-row>
                            </div>
                        </v-expand-transition>

                        <!-- separacion_liquidos_solidos -->
                        <v-checkbox
                            :model-value="getSub('bariatrica', 'separacion_liquidos_solidos', false)"
                            label="Cumple separación líquidos / sólidos"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('bariatrica', 'separacion_liquidos_solidos', v)"
                        />

                        <!-- nausea_vomito_disfagia -->
                        <v-checkbox
                            :model-value="getSub('bariatrica', 'nausea_vomito_disfagia_check', false)"
                            label="Náusea / vómito / disfagia"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('bariatrica', 'nausea_vomito_disfagia_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('bariatrica', 'nausea_vomito_disfagia_check')" class="px-6 pb-2">
                                <v-textarea
                                    :model-value="getSub('bariatrica', 'nausea_vomito_disfagia_notas', '')"
                                    label="Náusea / vómito / disfagia"
                                    rows="2"
                                    auto-grow
                                    variant="outlined"
                                    density="comfortable"
                                    @update:model-value="(v) => setSub('bariatrica', 'nausea_vomito_disfagia_notas', v)"
                                />
                            </div>
                        </v-expand-transition>

                        <!-- reflujo_manga -->
                        <v-checkbox
                            :model-value="getSub('bariatrica', 'reflujo_manga_check', false)"
                            label="Reflujo (especialmente manga)"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('bariatrica', 'reflujo_manga_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('bariatrica', 'reflujo_manga_check')" class="px-6 pb-2">
                                <div class="text-caption text-medium-emphasis mb-1">Especialmente manga</div>
                                <v-textarea
                                    :model-value="getSub('bariatrica', 'reflujo_manga_notas', '')"
                                    label="Reflujo"
                                    rows="2"
                                    auto-grow
                                    variant="outlined"
                                    density="comfortable"
                                    @update:model-value="(v) => setSub('bariatrica', 'reflujo_manga_notas', v)"
                                />
                            </div>
                        </v-expand-transition>

                        <!-- dumping_bypass -->
                        <v-checkbox
                            :model-value="getSub('bariatrica', 'dumping_bypass_check', false)"
                            label="Dumping (bypass)"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('bariatrica', 'dumping_bypass_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('bariatrica', 'dumping_bypass_check')" class="px-6 pb-2">
                                <v-textarea
                                    :model-value="getSub('bariatrica', 'dumping_bypass_notas', '')"
                                    label="Gatillos identificados"
                                    rows="2"
                                    auto-grow
                                    variant="outlined"
                                    density="comfortable"
                                    @update:model-value="(v) => setSub('bariatrica', 'dumping_bypass_notas', v)"
                                />
                            </div>
                        </v-expand-transition>

                        <!-- estrenimiento_deshidratacion -->
                        <v-checkbox
                            :model-value="getSub('bariatrica', 'estrenimiento_deshidratacion_check', false)"
                            label="Estreñimiento / deshidratación"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('bariatrica', 'estrenimiento_deshidratacion_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('bariatrica', 'estrenimiento_deshidratacion_check')" class="px-6 pb-2">
                                <v-checkbox
                                    :model-value="getSub('bariatrica', 'orina_oscura', false)"
                                    label="Orina oscura"
                                    density="compact"
                                    hide-details
                                    @update:model-value="(v) => setSub('bariatrica', 'orina_oscura', v)"
                                />
                            </div>
                        </v-expand-transition>

                        <!-- suplementacion_completa -->
                        <v-checkbox
                            :model-value="getSub('bariatrica', 'suplementacion_completa_check', false)"
                            label="Suplementación completa (MVI, Ca+D, B12, hierro)"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('bariatrica', 'suplementacion_completa_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('bariatrica', 'suplementacion_completa_check')" class="px-6 pb-2">
                                <v-textarea
                                    :model-value="getSub('bariatrica', 'suplementacion_detalle', '')"
                                    label="Detalle suplementos"
                                    rows="2"
                                    auto-grow
                                    variant="outlined"
                                    density="comfortable"
                                    @update:model-value="(v) => setSub('bariatrica', 'suplementacion_detalle', v)"
                                />
                            </div>
                        </v-expand-transition>

                        <!-- senales_alarma (card con 6 checkboxes) -->
                        <v-card variant="tonal" :color="algunaSenalAlarma ? 'error' : 'surface-variant'" class="pa-3 my-3">
                            <div class="text-subtitle-2 mb-2">Señales de alarma</div>
                            <v-row dense>
                                <v-col v-for="s in senalesAlarmaKeys" :key="s.key" cols="12" sm="6" md="4">
                                    <v-checkbox
                                        :model-value="getDeep3('bariatrica', 'senales_alarma', s.key, false)"
                                        :label="s.label"
                                        density="compact"
                                        hide-details
                                        @update:model-value="(v) => setDeep3('bariatrica', 'senales_alarma', s.key, v)"
                                    />
                                </v-col>
                            </v-row>
                        </v-card>

                        <!-- animo_adiccion -->
                        <v-checkbox
                            :model-value="getSub('bariatrica', 'animo_adiccion_check', false)"
                            label="Ánimo / adicción transferida"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('bariatrica', 'animo_adiccion_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('bariatrica', 'animo_adiccion_check')" class="px-6 pb-2">
                                <v-textarea
                                    :model-value="getSub('bariatrica', 'animo_adiccion_notas', '')"
                                    label="Sueño, riesgo adicción transferida"
                                    rows="2"
                                    auto-grow
                                    variant="outlined"
                                    density="comfortable"
                                    @update:model-value="(v) => setSub('bariatrica', 'animo_adiccion_notas', v)"
                                />
                            </div>
                        </v-expand-transition>

                        <!-- actividad_fisica_bariat -->
                        <v-checkbox
                            :model-value="getSub('bariatrica', 'actividad_fisica_bariat_check', false)"
                            label="Actividad física"
                            density="compact"
                            hide-details
                            @update:model-value="(v) => setSub('bariatrica', 'actividad_fisica_bariat_check', v)"
                        />
                        <v-expand-transition>
                            <div v-if="getSub('bariatrica', 'actividad_fisica_bariat_check')" class="px-6 pb-2">
                                <v-textarea
                                    :model-value="getSub('bariatrica', 'actividad_fisica_bariat_notas', '')"
                                    label="Fuerza/cardio, pérdida cabello"
                                    rows="2"
                                    auto-grow
                                    variant="outlined"
                                    density="comfortable"
                                    @update:model-value="(v) => setSub('bariatrica', 'actividad_fisica_bariat_notas', v)"
                                />
                            </div>
                        </v-expand-transition>

                        <v-divider class="my-4" />

                        <v-textarea
                            :model-value="getSub('bariatrica', 'notas_post_op', '')"
                            label="Notas post-op (S/O/A/P libre)"
                            rows="4"
                            auto-grow
                            variant="outlined"
                            density="comfortable"
                            @update:model-value="(v) => setSub('bariatrica', 'notas_post_op', v)"
                        />
                    </v-card>
                </v-window-item>
            </v-window>
        </template>
    </div>
</template>
