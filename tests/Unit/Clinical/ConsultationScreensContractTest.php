<?php

namespace Tests\Unit\Clinical;

use PHPUnit\Framework\TestCase;

/**
 * Contrato de las pantallas de consulta (auditoría 2026-11-28, `verificacion/guardado-consultas.md`).
 * Prueba de fuente: lee `resources/js` sin base ni navegador. No sustituye la prueba en pantalla.
 */
class ConsultationScreensContractTest extends TestCase
{
    private function vue(string $relative): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/'.$relative);
    }

    public function test_d02_editar_manda_la_orden_que_corrige_y_ensena_las_demas_como_texto(): void
    {
        $edit = $this->vue('Pages/V2/Consultations/Edit.vue');

        $this->assertStringContainsString('medical_order_id', $edit, 'Edit no dice qué orden corrige');
        $this->assertMatchesRegularExpression('/otherOrders[\s\S]*v-for="[^"]*in otherOrders"/', $edit, 'Edit no enseña las demás órdenes');
        $this->assertDoesNotMatchRegularExpression('/v-html="[^"]*(otherOrder|order\.content|orderText)/', $edit, 'Las demás órdenes van como texto');
    }

    public function test_d12_cada_pantalla_de_guardado_muestra_el_motivo_del_rechazo(): void
    {
        foreach ([
            'Pages/V2/Consultations/Create.vue',
            'Pages/V2/Consultations/Edit.vue',
            'Pages/V2/Patients/Consultations/Create.vue',
            'Pages/V2/Patients/Consultations/Index.vue',
        ] as $file) {
            $src = $this->vue($file);
            $this->assertStringContainsString('useConsultationSaveErrors', $src, "{$file} no usa el aviso de rechazo");
            $this->assertStringContainsString('<ConsultationSaveErrors', $src, "{$file} no pinta los motivos del rechazo");
        }

        $composable = $this->vue('composables/useConsultationSaveErrors.js');
        $this->assertStringContainsString("router.on('invalid'", $composable, 'Un 419 o 500 debe explicarse sin la ventana de error de Inertia');
        $this->assertStringContainsString('419', $composable);
        $this->assertDoesNotMatchRegularExpression('/v-html/', $this->vue('Components/V2/ConsultationSaveErrors.vue'));
    }

    public function test_d12_el_dialogo_corto_marca_el_error_en_cada_campo(): void
    {
        $index = $this->vue('Pages/V2/Patients/Consultations/Index.vue');

        foreach (['consulted_at', 'doctor_id', 'visit_kind', 'clinic_or_hospital', 'reason', 'subjective', 'objective', 'assessment', 'plan'] as $field) {
            $this->assertStringContainsString("form.errors.{$field}", $index, "El diálogo corto no marca {$field}");
        }
    }

    public function test_n4_el_dialogo_corto_no_ofrece_quitar_al_medico_al_editar(): void
    {
        // N4: al editar, el médico en blanco es «sin cambio»; «—» solo se ofrece al crear o si la consulta no tenía médico.
        $this->assertMatchesRegularExpression(
            "/const doctorOptions = computed\\(\\(\\) => \\[\\s*\\.\\.\\.\\(!editing\\.value \\|\\| !editing\\.value\\.doctor_id \\? \\[\\{ id: null, name: '—' \\}\\] : \\[\\]\\)/",
            $this->vue('Pages/V2/Patients/Consultations/Index.vue'),
        );
    }

    public function test_d13_no_se_pierde_lo_escrito_al_salir_de_la_captura(): void
    {
        foreach (['Pages/V2/Consultations/Create.vue', 'Pages/V2/Consultations/Edit.vue'] as $file) {
            $this->assertStringContainsString('useUnsavedChangesGuard', $this->vue($file), $file);
        }
        $this->assertStringContainsString('beforeunload', $this->vue('composables/useUnsavedChangesGuard.js'));

        $edit = $this->vue('Pages/V2/Consultations/Edit.vue');
        $this->assertDoesNotMatchRegularExpression("/@click=\"router\.visit\(route\('voice-dictation\.start'/", $edit, 'El dictado desde Editar no debe salir sin preguntar');
        $this->assertMatchesRegularExpression('/function openDictation[\s\S]{0,400}hasUnsavedChanges\(\)/', $edit);

        foreach (['localStorage', 'sessionStorage', 'rememberKey', 'useRemember'] as $borrador) {
            $this->assertStringNotContainsString($borrador, $this->vue('composables/useUnsavedChangesGuard.js'), 'Sin borradores (decisión del dueño)');
        }
    }

    public function test_d14_la_vista_ensena_lo_que_la_captura_permite_llenar(): void
    {
        $show = $this->vue('Pages/V2/Consultations/Show.vue');

        foreach (['extra_notes', 'review_of_systems', 'physical_exam', 'clinic_or_hospital', 'controlled_group', 'expiry_date', 'vaccine_code',
                  'study_orders', 'allergy_status', 'diag.notes',
                  'surgical_note.anesthesiologist', 'surgical_note.assistants', 'surgical_note.diagnosis_pre_op', 'surgical_note.diagnosis_post_op',
                  'surgical_note.surgery_time', 'surgical_note.findings', 'surgical_note.procedure_description'] as $field) {
            $this->assertStringContainsString($field, $show, "Show.vue no muestra {$field}");
        }
        foreach (['surgical_note.procedure_name', 'surgical_note.start_time', 'surgical_note.end_time', 'surgical_note.description', 'surgical_note.notes'] as $ghost) {
            $this->assertStringNotContainsString($ghost, $show, "Show.vue lee {$ghost}, que no existe en consultation_surgical_notes");
        }
        $this->assertDoesNotMatchRegularExpression('/v-html="[^"]*(extra_notes|review_of_systems|physical_exam|study_order|surgical_note)/', $show, 'Lo nuevo se pinta como texto');
    }

    public function test_d18_editar_carga_primero_el_diagnostico_principal(): void
    {
        // DiagnosisManager marca como principal el primero de la lista y el servidor guarda por posición.
        $this->assertMatchesRegularExpression(
            '/const initialDiagnoses = \[\.\.\.\(props\.consultation\.diagnoses \|\| \[\]\)\]\.sort\(\(a, b\) => Number\(!!b\.is_primary\) - Number\(!!a\.is_primary\)\)/',
            $this->vue('Pages/V2/Consultations/Edit.vue'),
            'Edit.vue debe cargar primero el diagnóstico que ya era principal',
        );
    }
}
