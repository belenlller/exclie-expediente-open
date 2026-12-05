<?php

namespace Tests\Feature\Security;

use App\Models\Consultation;
use App\Models\ConsultationInsuranceReport;
use App\Models\ConsultationPrescription;
use App\Models\MedicalReport;
use App\Models\Patient;
use App\Models\PrescriptionTemplate;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * H8 y H14 (listas) de la verificación de acceso a consultas, 2026-11-28: los impresos y documentos de la consulta
 * (receta, orden, informes, formato de aseguradora, informe médico) y las lecturas de sus hijos solo comprobaban el
 * establecimiento, o ni eso. Regla (ConsultationPolicy::readRecord, corregida tras la segunda lectura del 2026-11-28,
 * hallazgo 4): en el establecimiento actual, el autor, el titular y el equipo activo de cualquiera de los dos pasan;
 * los demás, si el paciente es visible (ConsultationAccessGuard::patientIsVisible). La vista por consulta
 * (view_all_consultations) NO se aplica todavía: espera decisión del dueño (H4/H9).
 */
class AccesoConsultasImpresosTest extends AccesoConsultasTestCase
{
    private Consultation $consultaB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->consultaB = $this->nuevaConsulta($this->medicoB, null);
        ConsultationPrescription::create([
            'consultation_id' => $this->consultaB->id, 'medication' => 'Medicamento ficticio', 'dosage' => '1 tableta', 'frequency' => 'cada 8 horas',
        ]);
        ConsultationPrescription::create([
            'consultation_id' => $this->consulta->id, 'medication' => 'Medicamento ficticio', 'dosage' => '1 tableta', 'frequency' => 'cada 8 horas',
        ]);
    }

    private function venceElAccesoDeB(): void
    {
        DB::table('doctor_patient')->where('patient_id', $this->paciente->id)->where('user_id', $this->medicoB->id)
            ->update(['access_expires_at' => now()->subDay()]);
    }

    private function plantillaInforme($usuario): PrescriptionTemplate
    {
        return PrescriptionTemplate::create([
            'user_id' => $usuario->id, 'type' => 'insurance_report', 'name' => 'Informe ficticio', 'is_active' => true, 'layout_data' => [],
        ]);
    }

    private function informeAseguradora(Consultation $c, $autor): ConsultationInsuranceReport
    {
        $rel = 'informes-test/impresos-'.uniqid().'.pdf';
        @mkdir(dirname(storage_path('app/'.$rel)), 0775, true);
        file_put_contents(storage_path('app/'.$rel), '%PDF-1.4 sintetico');

        return ConsultationInsuranceReport::create([
            'consultation_id' => $c->id, 'user_id' => $autor->id,
            'aseguradora_key' => 'demo', 'aseguradora_name' => 'Demo', 'pdf_path' => $rel, 'pdf_filename' => 'informe.pdf',
        ]);
    }

    public static function lecturasPorConsulta(): array
    {
        return [
            'receta V1' => ['clinical.consultations.print-prescription', []],
            'receta V2' => ['v2.consultations.print-prescription', []],
            'orden de estudios' => ['clinical.consultations.print-study-order', []],
            'diagnósticos' => ['consultations.diagnoses.index', []],
            'multimedia' => ['consultations.media.index', []],
            'fotos' => ['clinical.consultations.photos.index', []],
            'formato de aseguradora' => ['clinical.consultations.insurance-form', ['insurer' => 'axa']],
            'lista de informes de aseguradora (H14)' => ['clinical.consultations.informes.index', []],
            'lista de informes médicos (H14)' => ['clinical.consultations.medical-reports.index', []],
        ];
    }

    #[DataProvider('lecturasSinFormatoDeAseguradora')]
    public function test_h8_con_el_acceso_al_paciente_vencido_el_autor_sigue_leyendo_impresos_e_hijos_de_su_consulta(string $ruta, array $extra): void
    {
        $this->venceElAccesoDeB();

        $this->actingAs($this->medicoB)
            ->get(route($ruta, ['consultation' => $this->consultaB] + $extra))
            ->assertOk();
    }

    #[DataProvider('lecturasPorConsulta')]
    public function test_h8_el_invitado_sin_relacion_con_la_consulta_y_sin_acceso_vigente_no_los_lee(string $ruta, array $extra): void
    {
        $this->venceElAccesoDeB();

        $this->actingAs($this->medicoB)
            ->get(route($ruta, ['consultation' => $this->consulta] + $extra))
            ->assertNotFound();
    }

    #[DataProvider('lecturasPorConsulta')]
    public function test_h8_quien_ve_al_paciente_sigue_leyendo_impresos_e_hijos(string $ruta, array $extra): void
    {
        $this->actingAs($this->medicaA)
            ->get(route($ruta, ['consultation' => $this->consulta] + $extra))
            ->assertOk();
    }

    /**
     * Sin el formato de aseguradora: cuando el usuario no ve al paciente (acceso vencido, paciente heredado),
     * InsuranceFormController lee $consultation->patient (null por el scope) y responde 500 desde antes de esta rama
     * (defecto previo; la segunda lectura lo registró como D6 y Pleg). Queda anotado, no se corrige aquí.
     */
    public static function lecturasSinFormatoDeAseguradora(): array
    {
        return array_diff_key(self::lecturasPorConsulta(), ['formato de aseguradora' => true]);
    }

    /** Paciente heredado sin creador ni filas en doctor_patient: lo alcanzan la autora de la consulta y su equipo. */
    #[DataProvider('lecturasSinFormatoDeAseguradora')]
    public function test_h8_en_el_paciente_heredado_sin_filas_la_autora_y_su_equipo_siguen_leyendo(string $ruta, array $extra): void
    {
        $heredado = Patient::factory()->create(['organization_id' => $this->orgA->id, 'created_by_user_id' => null]);
        $consulta = $this->nuevaConsulta($this->medicaA, $this->doctorA, [], $heredado);
        $asistente = $this->usuario('asistente-a', 'Asistente', $this->orgA);
        $this->alEquipoDe($this->medicaA, $asistente, $this->orgA);

        $this->actingAs($this->medicaA)->get(route($ruta, ['consultation' => $consulta] + $extra))->assertOk();
        $this->actingAs($asistente)->get(route($ruta, ['consultation' => $consulta] + $extra))->assertOk();
    }

    public function test_h8_con_el_acceso_vencido_el_autor_sigue_sacando_informes_y_formatos_de_su_consulta(): void
    {
        $plantilla = $this->plantillaInforme($this->medicoB);
        $informe = $this->informeAseguradora($this->consultaB, $this->medicoB);
        $reporte = MedicalReport::create([
            'consultation_id' => $this->consultaB->id, 'template_id' => $plantilla->id, 'external_data' => [], 'generated_at' => now(),
        ]);
        $this->venceElAccesoDeB();

        $this->actingAs($this->medicoB)->get(route('clinical.consultations.print-insurance-report', $this->consultaB))->assertOk();
        $this->actingAs($this->medicoB)->get(route('clinical.consultations.informes.download', $informe))->assertOk();
        $this->actingAs($this->medicoB)
            ->post(route('clinical.consultations.medical-reports.store', $this->consultaB), ['template_id' => $plantilla->id])
            ->assertOk();
        $this->actingAs($this->medicoB)->get(route('clinical.medical-reports.regenerate', $reporte))->assertOk();

        @unlink(storage_path('app/'.$informe->pdf_path));
    }

    public function test_h8_quien_ve_al_paciente_sigue_sacando_informes_y_formatos(): void
    {
        $plantilla = $this->plantillaInforme($this->medicaA);
        $informe = $this->informeAseguradora($this->consulta, $this->medicaA);
        $reporte = MedicalReport::create([
            'consultation_id' => $this->consulta->id, 'template_id' => $plantilla->id, 'external_data' => [], 'generated_at' => now(),
        ]);

        $this->actingAs($this->medicaA)->get(route('clinical.consultations.print-insurance-report', $this->consulta))->assertOk();
        $this->actingAs($this->medicaA)->get(route('clinical.consultations.informes.download', $informe))->assertOk();
        $this->actingAs($this->medicaA)
            ->post(route('clinical.consultations.medical-reports.store', $this->consulta), ['template_id' => $plantilla->id])
            ->assertOk();
        $this->actingAs($this->medicaA)->get(route('clinical.medical-reports.regenerate', $reporte))->assertOk();

        @unlink(storage_path('app/'.$informe->pdf_path));
    }

    public function test_h8_el_autor_con_acceso_vigente_sigue_imprimiendo_su_receta(): void
    {
        $this->actingAs($this->medicoB)
            ->get(route('clinical.consultations.print-prescription', $this->consultaB))
            ->assertOk();
    }

    public function test_h8_la_recepcion_del_equipo_sigue_imprimiendo_la_receta(): void
    {
        $recepcion = $this->usuario('recepcion-a', 'Asistente', $this->orgA);
        $this->alEquipoDe($this->medicaA, $recepcion, $this->orgA);

        $this->actingAs($recepcion)
            ->get(route('clinical.consultations.print-prescription', $this->consulta))
            ->assertOk();
    }
}
