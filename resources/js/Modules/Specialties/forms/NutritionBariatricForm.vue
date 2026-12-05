<script setup>
import { computed, watchEffect, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';

import ContextoBlock from './nutrition_bariatric/blocks/ContextoBlock.vue';
import AntropometriaBlock from './nutrition_bariatric/blocks/AntropometriaBlock.vue';
import HistoriaPesoBlock from './nutrition_bariatric/blocks/HistoriaPesoBlock.vue';
import ComorbilidadesBlock from './nutrition_bariatric/blocks/ComorbilidadesBlock.vue';
import MedicamentosBlock from './nutrition_bariatric/blocks/MedicamentosBlock.vue';
import EstiloVidaBlock from './nutrition_bariatric/blocks/EstiloVidaBlock.vue';
import DietaBlock from './nutrition_bariatric/blocks/DietaBlock.vue';
import LaboratoriosBlock from './nutrition_bariatric/blocks/LaboratoriosBlock.vue';
import BariatriaPostopBlock from './nutrition_bariatric/blocks/BariatriaPostopBlock.vue';
import PlanNutricionalBlock from './nutrition_bariatric/blocks/PlanNutricionalBlock.vue';

import AntecedentesHFBlock from './nutrition_bariatric/blocks/AntecedentesHFBlock.vue';
import AntecedentesPPExtBlock from './nutrition_bariatric/blocks/AntecedentesPPExtBlock.vue';
import TamizSintomasBlock from './nutrition_bariatric/blocks/TamizSintomasBlock.vue';
import TamizFarmacologicoBlock from './nutrition_bariatric/blocks/TamizFarmacologicoBlock.vue';
import TamizBariatricoBlock from './nutrition_bariatric/blocks/TamizBariatricoBlock.vue';

import ConsentimientosBlock from './nutrition_bariatric/blocks/ConsentimientosBlock.vue';
import FenotipoObesidadBlock from './nutrition_bariatric/blocks/FenotipoObesidadBlock.vue';
import NotaEvolucionBlock from './nutrition_bariatric/blocks/NotaEvolucionBlock.vue';

const props = defineProps({
    modelValue: { type: Object, default: () => ({}) },
    patient: { type: Object, default: null },
});
const emit = defineEmits(['update:modelValue']);

const data = computed({
    get: () => props.modelValue ?? {},
    set: (v) => emit('update:modelValue', v),
});

function toNumber(raw) {
    if (raw === '' || raw === null || raw === undefined) return null;
    const n = Number(raw);
    return Number.isFinite(n) ? n : null;
}

function setSection(name, value) {
    data.value = { ...(data.value ?? {}), [name]: value };
}

function sectionModel(name) {
    return computed({
        get: () => data.value?.[name] ?? {},
        set: (v) => setSection(name, v),
    });
}

const contexto = sectionModel('contexto');
const antropometria = sectionModel('antropometria');
const historiaPeso = sectionModel('historia_peso');
const comorbilidades = sectionModel('comorbilidades');
const medicamentos = sectionModel('medicamentos');
const estiloVida = sectionModel('estilo_vida');
const evaluacionDietetica = sectionModel('evaluacion_dietetica');
const laboratorios = sectionModel('laboratorios');
const bariatria = sectionModel('bariatria');
const planNutricional = sectionModel('plan_nutricional');

const antecedentesHf = sectionModel('antecedentes_hf');
const antecedentesPpExt = sectionModel('antecedentes_pp_ext');
const tamizSintomas = sectionModel('tamiz_sintomas');
const tamizFarmacologico = sectionModel('tamiz_farmacologico');
const tamizBariatrico = sectionModel('tamiz_bariatrico');

const consentimientos = sectionModel('consentimientos');
const fenotipoObesidad = sectionModel('fenotipo_obesidad');
const notaEvolucion = sectionModel('nota_evolucion');

const page = usePage();
const showCoreBlocks = computed(
    () => !!page.props?.userCustomization?.ux_overrides?.show_bariatric_blocks,
);
const isSubsequent = computed(
    () => Number(page.props?.consultation_count ?? 0) > 0,
);

// Cross-reference (solo lectura) para bloques CORE.
const ahfData = computed(() => data.value?.antecedentes_hf ?? {});
const appData = computed(() => data.value?.antecedentes_pp_ext ?? {});
const antropometriaData = computed(() => data.value?.antropometria ?? {});
const laboratoriosData = computed(() => data.value?.laboratorios ?? {});
const tamizSintomasData = computed(() => data.value?.tamiz_sintomas ?? {});
const bariatriaPostopData = computed(() => data.value?.bariatria ?? {});

// Cálculos derivados cross-sección (IMC, RCC, HOMA-IR, %EWL).
watchEffect(() => {
    if ((data.value?.version ?? null) === null) {
        data.value = { ...(data.value ?? {}), version: 1 };
    }

    const ant = data.value?.antropometria ?? {};
    const peso = toNumber(ant.peso_kg);
    const talla = toNumber(ant.talla_m);
    if (peso && talla && talla > 0) {
        const imc = Number((peso / (talla * talla)).toFixed(2));
        if (ant.imc !== imc) setSection('antropometria', { ...ant, imc });
    } else if (ant.imc !== null && ant.imc !== undefined) {
        setSection('antropometria', { ...ant, imc: null });
    }

    const ant2 = data.value?.antropometria ?? {};
    const cintura = toNumber(ant2.cintura_cm);
    const cadera = toNumber(ant2.cadera_cm);
    if (cintura && cadera && cadera > 0) {
        const rcc = Number((cintura / cadera).toFixed(3));
        if (ant2.relacion_cintura_cadera !== rcc) setSection('antropometria', { ...ant2, relacion_cintura_cadera: rcc });
    } else if (ant2.relacion_cintura_cadera !== null && ant2.relacion_cintura_cadera !== undefined) {
        setSection('antropometria', { ...ant2, relacion_cintura_cadera: null });
    }

    const labs = data.value?.laboratorios ?? {};
    const glucosa = toNumber(labs.glucosa_mg_dl);
    const insulina = toNumber(labs.insulina_uui_ml);
    if (glucosa && insulina) {
        const homa = Number(((glucosa * insulina) / 405).toFixed(2));
        if (labs.homa_ir !== homa) setSection('laboratorios', { ...labs, homa_ir: homa });
    } else if (labs.homa_ir !== null && labs.homa_ir !== undefined) {
        setSection('laboratorios', { ...labs, homa_ir: null });
    }

    const bar = data.value?.bariatria ?? {};
    const hasSurgery = !!bar.has_surgery;
    const preop = toNumber(bar.peso_preop_kg);
    const actual = toNumber(bar.peso_actual_kg);
    const tallaRef = toNumber(data.value?.antropometria?.talla_m);
    const ideal = (tallaRef && tallaRef > 0) ? 25 * tallaRef * tallaRef : null;
    if (hasSurgery && preop && actual && ideal && (preop - ideal) > 0) {
        const ewl = Number((((preop - actual) / (preop - ideal)) * 100).toFixed(1));
        if (bar.exceso_peso_perdido_pct !== ewl) setSection('bariatria', { ...bar, exceso_peso_perdido_pct: ewl });
    } else if (bar.exceso_peso_perdido_pct !== null && bar.exceso_peso_perdido_pct !== undefined) {
        setSection('bariatria', { ...bar, exceso_peso_perdido_pct: null });
    }
});

const expandedSections = ref(['contexto', 'antropometria', 'evaluacion', 'plan']);
</script>

<template>
    <div class="d-flex flex-column ga-2">
        <v-expansion-panels v-model="expandedSections" multiple variant="accordion">
            <v-expansion-panel v-if="showCoreBlocks" value="consentimientos">
                <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                    Consentimientos Informados (NOM-004)
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <ConsentimientosBlock v-model="consentimientos" />
                </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel value="contexto">
                <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                    A1) Contexto
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <ContextoBlock v-model="contexto" />
                </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel value="antropometria">
                <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                    A2) Antropometría extendida
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <AntropometriaBlock v-model="antropometria" />
                </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel value="historia_peso">
                <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                    A3) Historia de peso
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <HistoriaPesoBlock v-model="historiaPeso" />
                </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel value="comorbilidades">
                <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                    A4) Comorbilidades
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <ComorbilidadesBlock v-model="comorbilidades" />
                </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel value="medicamentos">
                <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                    A5) Medicamentos / suplementos
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <MedicamentosBlock v-model="medicamentos" />
                </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel value="estilo_vida">
                <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                    A6) Estilo de vida
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <EstiloVidaBlock v-model="estiloVida" />
                </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel value="evaluacion">
                <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                    A7) Evaluación dietética
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <DietaBlock v-model="evaluacionDietetica" />
                </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel value="laboratorios">
                <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                    A8) Laboratorios (opcional)
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <LaboratoriosBlock v-model="laboratorios" />
                </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel value="bariatria">
                <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                    A9) Bariatría (solo si aplica)
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <BariatriaPostopBlock v-model="bariatria" />
                </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel value="plan">
                <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                    A10) Plan nutricional
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <PlanNutricionalBlock
                        v-model="planNutricional"
                        :antropometria="antropometriaData"
                        :patient="patient"
                    />
                </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel v-if="showCoreBlocks" value="antecedentes_hf">
                <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                    B3) Antecedentes Heredofamiliares
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <AntecedentesHFBlock v-model="antecedentesHf" />
                </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel v-if="showCoreBlocks" value="antecedentes_pp_ext">
                <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                    B4) Antecedentes Personales Patológicos
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <AntecedentesPPExtBlock v-model="antecedentesPpExt" />
                </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel v-if="showCoreBlocks" value="tamiz_sintomas">
                <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                    Tamiz de Síntomas y Escalas
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <TamizSintomasBlock v-model="tamizSintomas" />
                </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel v-if="showCoreBlocks" value="fenotipo_obesidad">
                <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                    Fenotipo de Obesidad
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <FenotipoObesidadBlock
                        v-model="fenotipoObesidad"
                        :antropometria="antropometriaData"
                        :laboratorios="laboratoriosData"
                        :antecedentes="appData"
                        :tamiz-sintomas="tamizSintomasData"
                    />
                </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel v-if="showCoreBlocks" value="tamiz_farmacologico">
                <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                    Tamiz de Contraindicaciones — Farmacoterapia
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <TamizFarmacologicoBlock
                        v-model="tamizFarmacologico"
                        :ahf="ahfData"
                        :app="appData"
                    />
                </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel v-if="showCoreBlocks" value="tamiz_bariatrico">
                <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                    Tamiz para Cirugía Bariátrica/Metabólica (ASMBS/IFSO)
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <TamizBariatricoBlock
                        v-model="tamizBariatrico"
                        :antropometria="antropometriaData"
                    />
                </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel v-if="showCoreBlocks && isSubsequent" value="nota_evolucion">
                <v-expansion-panel-title class="text-subtitle-2 font-weight-medium">
                    Nota de Evolución — Cita Subsecuente
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <NotaEvolucionBlock
                        v-model="notaEvolucion"
                        :is-subsequent="isSubsequent"
                        :bariatria-postop="bariatriaPostopData"
                    />
                </v-expansion-panel-text>
            </v-expansion-panel>
        </v-expansion-panels>
    </div>
</template>
