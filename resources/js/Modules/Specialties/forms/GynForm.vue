<script setup>
import DateTextField from '@/Components/V2/DateTextField.vue';
import { computed, ref } from 'vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
    patient: { type: Object, default: null },
    // Antecedente gineco-obstétrico de la paciente (texto), como referencia arriba del formulario.
    historySummary: { type: String, default: null },
});
const emit = defineEmits(['update:modelValue']);

const data = computed({
    get: () => props.modelValue ?? {},
    set: (v) => emit('update:modelValue', v),
});

function update(section, key, value) {
    const current = { ...data.value };
    current[section] = { ...(current[section] ?? {}), [key]: value };
    data.value = current;
}

// Claves planas de las consultas migradas de FileMaker (GINECO_IMPORTADA) → sección/clave actual.
// Se leen como respaldo; al editar se escriben en la forma actual.
const LEGACY_FLAT = {
    'gyn.fum': 'fum',
    'exam.genitales_externos': 'genitales_externos',
    'exam.mama_derecha': 'mama_derecha',
    'exam.mama_izquierda': 'mama_izquierda',
    'exam.notas': 'palpacion',
    'exam.colposcopia': 'colposcopia_text',
    'sonografia.utero': 'utero',
    'sonografia.ovario_derecho': 'ovario_derecho',
    'sonografia.ovario_izquierdo': 'ovario_izquierdo',
    'sonografia.hallazgos': 'sonografia_endo',
    'sonografia.impresion': 'impresion_gi',
    'seguimiento.proxima_cita': 'f_prox_cita',
};

function get(section, key, fallback = null) {
    const v = data.value?.[section]?.[key];
    if (v !== undefined && v !== null && v !== '') return v;
    const legacy = LEGACY_FLAT[`${section}.${key}`];
    if (legacy) {
        const lv = data.value?.[legacy];
        if (lv !== undefined && lv !== null && lv !== '') return lv;
    }
    return fallback;
}

const examFields = [
    ['mama_derecha', tr('Mama derecha')],
    ['mama_izquierda', tr('Mama izquierda')],
    ['genitales_externos', tr('Genitales externos')],
    ['vagina', tr('Vagina')],
    ['cervix', tr('Cérvix')],
    ['colposcopia', tr('Colposcopía')],
];

// Exploración y sonografía estructuradas: opcionales y plegadas. Una médica usuaria las escribe en el
// SOAP (Objetivo) y preguntó si eran necesarias (2026-10-20): no lo son; se abren solas si la
// consulta ya trae algo capturado ahí.
const hasExamData = computed(() => ['exam', 'sonografia'].some((section) =>
    Object.values(data.value?.[section] ?? {}).some((v) => v !== null && v !== '')
) || Object.entries(LEGACY_FLAT).some(([path, flat]) => /^(exam|sonografia)\./.test(path) && data.value?.[flat]));
const showExam = ref(hasExamData.value);

// Fechas de Papanicolaou y mamografía a mano, sin calendario (petición de la Dra.): acepta
// "15/03/2024", "03/2024", "2024" o "hace 1 año". Las fechas ISO viejas se muestran dd/mm/aaaa.
function looseDate(v) {
    const m = String(v ?? '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
    return m ? `${m[3]}/${m[2]}/${m[1]}` : (v ?? '');
}

const sonoFields = [
    ['utero', tr('Útero')],
    ['ovario_derecho', tr('Ovario derecho')],
    ['ovario_izquierdo', tr('Ovario izquierdo')],
];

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
];

const dismenorreaOptions = [
    { title: tr('Ninguna'), value: 'Ninguna' },
    { title: tr('Leve'), value: 'Leve' },
    { title: tr('Moderada'), value: 'Moderada' },
    { title: tr('Severa'), value: 'Severa' },
];

const boolOptions = [
    { title: tr('Sí'), value: true },
    { title: tr('No'), value: false },
];
</script>

<template>
    <div class="d-flex flex-column ga-4">
        <v-alert v-if="historySummary" type="info" variant="tonal" density="compact" icon="mdi-history" class="text-body-2" style="white-space: pre-wrap;">
            <strong>Antecedentes registrados:</strong> {{ historySummary }}
            <div class="text-caption mt-1">Lo registrado ya viene precargado en los campos de abajo; corrige lo que haya cambiado.</div>
        </v-alert>

        <!-- Sección 1: Antecedentes Ginecológicos -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="pink">mdi-gender-female</v-icon>
                Antecedentes Ginecológicos
            </div>
            <v-row dense>
                <v-col cols="12" sm="6" md="3">
                    <DateTextField
                        :model-value="get('gyn', 'fum') || null"
                        @update:model-value="update('gyn', 'fum', $event)"
                        label="FUM"
                    />
                </v-col>
                <v-col cols="6" sm="3" md="3">
                    <v-text-field
                        :model-value="get('gyn', 'menarca', '')"
                        @update:model-value="update('gyn', 'menarca', +$event)"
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
                        :model-value="get('gyn', 'ivsa', '')"
                        @update:model-value="update('gyn', 'ivsa', +$event)"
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
                        :model-value="get('gyn', 'mpf', '')"
                        @update:model-value="update('gyn', 'mpf', $event)"
                        :items="mpfOptions"
                        label="MPF"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
            </v-row>

            <v-row dense class="mt-1">
                <v-col cols="6" sm="3">
                    <v-select
                        :model-value="get('gyn', 'ciclos_regulares', '')"
                        @update:model-value="update('gyn', 'ciclos_regulares', $event)"
                        :items="boolOptions"
                        label="Ciclos regulares"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('gyn', 'duracion_ciclo', '')"
                        @update:model-value="update('gyn', 'duracion_ciclo', +$event)"
                        label="Duración ciclo (días)"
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
                        :model-value="get('gyn', 'dias_sangrado', '')"
                        @update:model-value="update('gyn', 'dias_sangrado', +$event)"
                        label="Días sangrado"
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
                        :model-value="get('gyn', 'ritmo', '')"
                        @update:model-value="update('gyn', 'ritmo', $event)"
                        label="Ritmo"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        placeholder="ej. 28 x 4"
                    />
                </v-col>
            </v-row>

            <v-row dense class="mt-1">
                <v-col cols="6" sm="3">
                    <v-select
                        :model-value="get('gyn', 'dismenorrea', '')"
                        @update:model-value="update('gyn', 'dismenorrea', $event)"
                        :items="dismenorreaOptions"
                        label="Dismenorrea"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('gyn', 'lui', '')"
                        @update:model-value="update('gyn', 'lui', $event)"
                        label="LUI"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        placeholder="Legrado uterino instrumental"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="looseDate(get('gyn', 'pap_fecha', ''))"
                        @update:model-value="update('gyn', 'pap_fecha', $event)"
                        label="Papanicolaou (fecha)"
                        placeholder="15/03/2024, 2024 o 'hace 1 año'"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('gyn', 'pap_resultado', '')"
                        @update:model-value="update('gyn', 'pap_resultado', $event)"
                        label="PAP resultado"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
            </v-row>

            <v-row dense class="mt-1">
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="looseDate(get('gyn', 'mamografia_fecha', ''))"
                        @update:model-value="update('gyn', 'mamografia_fecha', $event)"
                        label="Mamografía (fecha)"
                        placeholder="15/03/2024, 2024 o 'hace 1 año'"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3">
                    <v-text-field
                        :model-value="get('gyn', 'mamografia_resultado', '')"
                        @update:model-value="update('gyn', 'mamografia_resultado', $event)"
                        label="Mamografía resultado"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
            </v-row>
        </div>

        <v-divider />

        <!-- Sección 2: Historia Obstétrica -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="purple">mdi-baby-carriage</v-icon>
                Historia Obstétrica (G, P, C, A)
            </div>
            <v-row dense>
                <v-col cols="6" sm="3" md="2">
                    <v-text-field
                        :model-value="get('ob_history', 'gestas', '')"
                        @update:model-value="update('ob_history', 'gestas', +$event)"
                        label="Gestas (G)"
                        type="number"
                        min="0"
                        max="20"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3" md="2">
                    <v-text-field
                        :model-value="get('ob_history', 'partos', '')"
                        @update:model-value="update('ob_history', 'partos', +$event)"
                        label="Partos (P)"
                        type="number"
                        min="0"
                        max="20"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3" md="2">
                    <v-text-field
                        :model-value="get('ob_history', 'cesareas', '')"
                        @update:model-value="update('ob_history', 'cesareas', +$event)"
                        label="Cesáreas (C)"
                        type="number"
                        min="0"
                        max="10"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3" md="2">
                    <v-text-field
                        :model-value="get('ob_history', 'abortos', '')"
                        @update:model-value="update('ob_history', 'abortos', +$event)"
                        label="Abortos (A)"
                        type="number"
                        min="0"
                        max="10"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
                <v-col cols="6" sm="3" md="2">
                    <v-text-field
                        :model-value="get('ob_history', 'ectopicos', '')"
                        @update:model-value="update('ob_history', 'ectopicos', +$event)"
                        label="Ectópicos"
                        type="number"
                        min="0"
                        max="10"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
            </v-row>

            <v-row dense class="mt-1">
                <v-col cols="6" sm="4">
                    <DateTextField
                        :model-value="get('ob_history', 'fup') || null"
                        @update:model-value="update('ob_history', 'fup', $event)"
                        label="FUP (últ. parto)"
                    />
                </v-col>
                <v-col cols="6" sm="4">
                    <DateTextField
                        :model-value="get('ob_history', 'fuc') || null"
                        @update:model-value="update('ob_history', 'fuc', $event)"
                        label="FUC (últ. cesárea)"
                    />
                </v-col>
                <v-col cols="12" sm="4">
                    <v-text-field
                        :model-value="get('ob_history', 'causa_cesarea', '')"
                        @update:model-value="update('ob_history', 'causa_cesarea', $event)"
                        label="Causa cesárea"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                    />
                </v-col>
            </v-row>

            <v-row dense class="mt-1">
                <v-col cols="6" sm="4">
                    <DateTextField
                        :model-value="get('ob_history', 'fua') || null"
                        @update:model-value="update('ob_history', 'fua', $event)"
                        label="FUA (últ. aborto)"
                    />
                </v-col>
                <v-col cols="6" sm="4">
                    <v-select
                        :model-value="get('ob_history', 'lactancia', '')"
                        @update:model-value="update('ob_history', 'lactancia', $event)"
                        :items="boolOptions"
                        label="Lactancia"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        clearable
                    />
                </v-col>
                <v-col cols="12" sm="4">
                    <v-text-field
                        :model-value="get('ob_history', 'tiempo_lactancia', '')"
                        @update:model-value="update('ob_history', 'tiempo_lactancia', $event)"
                        label="Tiempo lactancia"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        placeholder="ej. 6 meses"
                    />
                </v-col>
            </v-row>
        </div>

        <v-divider />

        <div v-if="!showExam">
            <v-btn variant="text" size="small" prepend-icon="mdi-chevron-down" @click="showExam = true">
                Exploración ginecológica y sonografía estructuradas (opcional)
            </v-btn>
        </div>

        <!-- Sección 3: Exploración Ginecológica -->
        <div v-if="showExam">
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="teal">mdi-stethoscope</v-icon>
                Exploración Ginecológica
            </div>
            <v-row dense>
                <v-col v-for="f in examFields" :key="f[0]" cols="12" sm="6">
                    <v-textarea
                        :model-value="get('exam', f[0], '')"
                        @update:model-value="update('exam', f[0], $event)"
                        :label="f[1]"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        rows="1"
                        auto-grow
                    />
                </v-col>
            </v-row>
            <v-textarea
                :model-value="get('exam', 'notas', '')"
                @update:model-value="update('exam', 'notas', $event)"
                label="Otros hallazgos de exploración"
                variant="outlined"
                density="compact"
                hide-details="auto"
                rows="2"
                auto-grow
                class="mt-2"
                placeholder="Espéculo, tacto bimanual, palpación..."
            />
        </div>

        <v-divider v-if="showExam" />

        <!-- Sección 3.5: Sonografía endovaginal -->
        <div v-if="showExam">
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="indigo">mdi-radiology-box-outline</v-icon>
                Sonografía endovaginal
            </div>
            <v-row dense>
                <v-col v-for="f in sonoFields" :key="f[0]" cols="12" sm="4">
                    <v-textarea
                        :model-value="get('sonografia', f[0], '')"
                        @update:model-value="update('sonografia', f[0], $event)"
                        :label="f[1]"
                        variant="outlined"
                        density="compact"
                        hide-details="auto"
                        rows="1"
                        auto-grow
                    />
                </v-col>
            </v-row>
            <v-textarea
                :model-value="get('sonografia', 'hallazgos', '')"
                @update:model-value="update('sonografia', 'hallazgos', $event)"
                label="Hallazgos sonográficos"
                variant="outlined"
                density="compact"
                hide-details="auto"
                rows="2"
                auto-grow
                class="mt-2"
            />
            <v-textarea
                :model-value="get('sonografia', 'impresion', '')"
                @update:model-value="update('sonografia', 'impresion', $event)"
                label="Impresión diagnóstica"
                variant="outlined"
                density="compact"
                hide-details="auto"
                rows="1"
                auto-grow
                class="mt-2"
            />
        </div>

        <v-divider />

        <!-- Sección 4: Estudios -->
        <div>
            <div class="text-subtitle-2 font-weight-medium mb-3">
                <v-icon size="small" class="mr-1" color="blue">mdi-flask</v-icon>
                Estudios
            </div>
            <v-textarea
                :model-value="get('studies', 'notas', '')"
                @update:model-value="update('studies', 'notas', $event)"
                label="Notas de estudios"
                variant="outlined"
                density="compact"
                hide-details="auto"
                rows="3"
                auto-grow
                placeholder="Citología, colposcopía, ultrasonido pélvico, etc."
            />
        </div>

        <v-divider />

        <!-- Seguimiento -->
        <v-row dense>
            <v-col cols="12" sm="4">
                <DateTextField
                        :model-value="get('seguimiento', 'proxima_cita') || null"
                        @update:model-value="update('seguimiento', 'proxima_cita', $event || null)"
                        label="Fecha próxima cita"
                    />
            </v-col>
        </v-row>
    </div>
</template>
