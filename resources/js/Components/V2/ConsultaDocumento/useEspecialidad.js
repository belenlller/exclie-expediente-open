import { computed, watch, onMounted } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { specialties as allSpecialties, byCode } from '@/Modules/Specialties/catalog';
import { tr } from '@/i18n/interfaz/index.js';

/**
 * Especialidad de la consulta para la pantalla nueva. Calca la lógica de ConsultationFormV2.vue (líneas 102-237
 * en a87eccb2): especialidades permitidas, «especialidad primero», selector de tipo gineco-obstétrico, cuestionarios,
 * guardado por código al cambiar de especialidad y precarga gineco-obstétrica. ConsultationFormV2 no se toca
 * (es de otra rama); cuando se pueda, esta lógica debería vivir en un solo composable que usen las dos pantallas.
 *
 * @param {object} form  el useForm de la página
 * @param {() => object|null} gynObPrefill  getter de la propiedad gynObPrefill
 */
export function useEspecialidad(form, gynObPrefill) {
    const page = usePage();

    const allowedSpecialties = computed(() => {
        const active = page.props.auth?.user?.active_specialties;
        if (Array.isArray(active) && active.length) {
            return allSpecialties.filter((s) => active.includes(s.code));
        }
        return allSpecialties;
    });

    const specialtyEntry = computed(() => byCode[form.specialty_code] ?? null);
    const specialtyFormComponent = computed(() => specialtyEntry.value?.form ?? null);
    const specialtyVisualComponent = computed(() => specialtyEntry.value?.visual ?? null);
    const isQuestionnaireSpecialty = computed(() => specialtyEntry.value?.kind === 'questionnaire');

    const isSpecialtyFirst = computed(() =>
        page.props.userCustomization?.ux_overrides?.specialty_first_layout === true
        && !!specialtyFormComponent.value
        && !isQuestionnaireSpecialty.value,
    );
    const specialtyFirstTitle = computed(() =>
        page.props.userCustomization?.custom_texts?.specialty_name || tr(specialtyEntry.value?.label) || tr('Consulta de especialidad'),
    );

    const activeSpecialtyCodes = computed(() => page.props.auth?.user?.active_specialties ?? []);
    const TYPE_LABELS = { gyn: 'Ginecológica', ob: 'Obstétrica', GINECO_IMPORTADA: 'Ginecológica', OBSTET_IMPORTADA: 'Obstétrica' };
    const TYPE_ICONS = { gyn: 'mdi-gender-female', ob: 'mdi-human-pregnant', GINECO_IMPORTADA: 'mdi-gender-female', OBSTET_IMPORTADA: 'mdi-human-pregnant' };

    const showTypeSelector = computed(() =>
        page.props.userCustomization?.ux_overrides?.consultation_type_selector === true
        && Array.isArray(activeSpecialtyCodes.value)
        && activeSpecialtyCodes.value.includes('gyn')
        && activeSpecialtyCodes.value.includes('ob')
        && !isQuestionnaireSpecialty.value
        && !isSpecialtyFirst.value,
    );
    // Consulta nueva: no hay consulta importada que bloquee el tipo (typeSelectorLocked es solo de Edit).
    const typeOptions = computed(() => allowedSpecialties.value.map((s) => ({
        code: s.code,
        label: TYPE_LABELS[s.code] ?? tr(s.label),
        icon: TYPE_ICONS[s.code] ?? 'mdi-stethoscope',
    })));
    const inlineSpecialty = computed(() => showTypeSelector.value && !!specialtyFormComponent.value);
    const inlineSpecialtyTitle = computed(() => {
        const code = form.specialty_code;
        return TYPE_LABELS[code] ? tr`Consulta ${TYPE_LABELS[code]}` : (tr(specialtyEntry.value?.label) ?? tr('Consulta de especialidad'));
    });

    // Al cambiar de especialidad se guarda lo capturado por código y se recupera si se regresa.
    const specialtyStash = {};
    let prefillApplied = {};

    function prefillSections(code, p) {
        return code === 'gyn' ? { gyn: p.gyn, ob_history: p.ob_history } : {};
    }

    function applyGynObPrefill() {
        const data = { ...(form.specialty_data || {}) };
        let changed = false;
        for (const [section, values] of Object.entries(prefillApplied)) {
            const current = { ...(data[section] || {}) };
            for (const [k, v] of Object.entries(values)) {
                if (current[k] === v) { delete current[k]; changed = true; }
            }
            data[section] = current;
        }
        prefillApplied = {};
        const prefill = gynObPrefill();
        const sections = prefill ? prefillSections(form.specialty_code, prefill) : {};
        for (const [section, values] of Object.entries(sections)) {
            const current = { ...(data[section] || {}) };
            for (const [k, v] of Object.entries(values || {})) {
                if (current[k] === undefined || current[k] === null || current[k] === '') {
                    current[k] = v;
                    (prefillApplied[section] ??= {})[k] = v;
                    changed = true;
                }
            }
            data[section] = current;
        }
        if (changed) form.specialty_data = data;
    }

    watch(() => form.specialty_code, (newCode, oldCode) => {
        if (newCode !== oldCode) {
            if (oldCode) {
                specialtyStash[oldCode] = { data: form.specialty_data, visual: form.specialty_visual_data };
            }
            form.specialty_data = (newCode && specialtyStash[newCode]?.data) || {};
            form.specialty_visual_data = (newCode && specialtyStash[newCode]?.visual) || {};
            prefillApplied = {};
            applyGynObPrefill();
        }
    });
    watch(gynObPrefill, applyGynObPrefill);
    onMounted(applyGynObPrefill);

    const hideConsultCharge = computed(() => page.props.userCustomization?.ux_overrides?.hide_consult_charge === true);
    const hideRevisionSistemas = computed(() => page.props.userCustomization?.ux_overrides?.hide_revision_por_sistemas === true);
    const labelExamenFisico = computed(() => page.props.userCustomization?.custom_texts?.label_examen_fisico_detallado || tr('Examen físico detallado'));

    return {
        allowedSpecialties,
        specialtyEntry,
        specialtyFormComponent,
        specialtyVisualComponent,
        isQuestionnaireSpecialty,
        isSpecialtyFirst,
        specialtyFirstTitle,
        showTypeSelector,
        typeOptions,
        inlineSpecialty,
        inlineSpecialtyTitle,
        TYPE_ICONS,
        hideConsultCharge,
        hideRevisionSistemas,
        labelExamenFisico,
    };
}
