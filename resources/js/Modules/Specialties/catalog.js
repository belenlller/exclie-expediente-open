import { markRaw } from 'vue';

import PlaceholderForm from './forms/PlaceholderForm.vue';
import PlaceholderVisual from './visuals/PlaceholderVisual.vue';

import GynForm from './forms/GynForm.vue';
import ObForm from './forms/ObForm.vue';
import ObVisual from './visuals/ObVisual.vue';

import GyneObForm from './forms/GyneObForm.vue';
import GyneObVisual from './visuals/GyneObVisual.vue';

import PediatricsForm from './forms/PediatricsForm.vue';
import PediatricsVisual from './visuals/PediatricsVisual.vue';

import InternalCardioForm from './forms/InternalCardioForm.vue';
import InternalCardioVisual from './visuals/InternalCardioVisual.vue';

import TraumaOrthoForm from './forms/TraumaOrthoForm.vue';
import TraumaOrthoVisual from './visuals/TraumaOrthoVisual.vue';

import NutritionBariatricForm from './forms/NutritionBariatricForm.vue';
import NutritionBariatricVisual from './visuals/NutritionBariatricVisual.vue';

import QuestionnaireForm from './forms/QuestionnaireForm.vue';

/**
 * Catálogo de especialidades clínicas dinámicas.
 *
 * Cada entrada mapea `code` → componente de formulario + componente visual.
 * Para agregar una nueva especialidad:
 * 1. Crear Form + Visual en forms/ y visuals/
 * 2. Importar aquí
 * 3. Reemplazar PlaceholderForm/PlaceholderVisual por el componente real
 */
export const specialties = [
    { code: 'gyn',           label: 'Ginecología',                     form: markRaw(GynForm),            visual: markRaw(PlaceholderVisual) },
    { code: 'ob',            label: 'Obstetricia',                     form: markRaw(ObForm),             visual: markRaw(ObVisual) },
    { code: 'peds',         label: 'Pediatría',                       form: markRaw(PediatricsForm),      visual: markRaw(PediatricsVisual) },
    { code: 'im_cardio',    label: 'Medicina Interna / Cardiología',   form: markRaw(InternalCardioForm),  visual: markRaw(InternalCardioVisual) },
    { code: 'trauma_ortho', label: 'Traumatología / Ortopedia',       form: markRaw(TraumaOrthoForm),     visual: markRaw(TraumaOrthoVisual) },

    // 🧩 Placeholders — reemplazar cuando se modelen
    { code: 'gastro', label: 'Gastroenterología',    form: markRaw(PlaceholderForm), visual: markRaw(PlaceholderVisual) },
    { code: 'derm',   label: 'Dermatología',         form: markRaw(PlaceholderForm), visual: markRaw(PlaceholderVisual) },
    { code: 'ent',    label: 'Otorrinolaringología',  form: markRaw(PlaceholderForm), visual: markRaw(PlaceholderVisual) },
    { code: 'oph',    label: 'Oftalmología',          form: markRaw(PlaceholderForm), visual: markRaw(PlaceholderVisual) },
    { code: 'odont',  label: 'Odontología',           form: markRaw(PlaceholderForm), visual: markRaw(PlaceholderVisual) },
    { code: 'psych',  label: 'Psiquiatría',           form: markRaw(PlaceholderForm), visual: markRaw(PlaceholderVisual) },
    { code: 'uro',    label: 'Urología',              form: markRaw(PlaceholderForm), visual: markRaw(PlaceholderVisual) },

    // Fase 3 — nuevas especialidades
    { code: 'nutrition_bariatric', label: 'Nutrición / Bariatría',  form: markRaw(NutritionBariatricForm), visual: markRaw(NutritionBariatricVisual) },
    { code: 'plastic_surgery',    label: 'Cirugía Plástica',       form: markRaw(PlaceholderForm), visual: markRaw(PlaceholderVisual) },
    { code: 'neurology',          label: 'Neurología',             form: markRaw(PlaceholderForm), visual: markRaw(PlaceholderVisual) },

    // Cuestionarios clínicos (psicología). kind='questionnaire' OCULTA los campos médicos
    // y muestra el motor de cuestionarios data-driven en su lugar.
    { code: 'questionnaires', label: 'Cuestionarios clínicos', kind: 'questionnaire', form: markRaw(QuestionnaireForm), visual: markRaw(PlaceholderVisual) },

    // Legacy — backward-compat para consultas existentes con gyn_ob
    { code: 'gyn_ob', label: 'Ginecología / Obstetricia (legacy)', form: markRaw(GyneObForm), visual: markRaw(GyneObVisual) },

    // Consultas migradas desde FileMaker (specialty_data JSON con campos custom)
    { code: 'GINECO_IMPORTADA', label: 'Consulta Ginecológica', form: markRaw(GynForm), visual: markRaw(PlaceholderVisual) },
    { code: 'OBSTET_IMPORTADA', label: 'Consulta Obstétrica',  form: markRaw(ObForm),  visual: markRaw(ObVisual) },
];

/** Lookup rápido por código */
export const byCode = Object.fromEntries(specialties.map(s => [s.code, s]));

/**
 * Exports de compatibilidad para Settings/Specialties.vue (existente en producción).
 * SPECIALTY_CATALOG: mapa code → { label, ... }
 * SPECIALTY_ORDER: array de codes en orden de presentación
 * tLabel: helper para obtener label traducible (por ahora retorna label directo)
 */
export const SPECIALTY_CATALOG = Object.fromEntries(
    specialties.map(s => [s.code, { label: s.label, code: s.code }])
);

export const SPECIALTY_ORDER = specialties.map(s => s.code);

export function tLabel(code, _locale = 'es') {
    return SPECIALTY_CATALOG[code]?.label ?? code;
}
