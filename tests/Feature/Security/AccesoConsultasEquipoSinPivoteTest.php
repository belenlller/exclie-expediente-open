<?php

namespace Tests\Feature\Security;

use App\Models\Consultation;
use App\Models\ConsultationInsuranceReport;
use App\Models\ConsultationPrescription;
use App\Models\Patient;
use App\Models\PrescriptionTemplate;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Aviso de Auditoría del 2026-11-28 (hallazgo R1 de la revisión del arreglo urgente): Patient::visibleTo no acepta
 * al paciente creado por el médico principal del equipo cuando no hay ninguna fila en doctor_patient, aunque el
 * scope global sí (el asistente lo ve en pantalla). En producción hay miles de pacientes así. Las compuertas de lectura
 * que agregó esta rama (ConsultationPolicy::readRecord, H8 y H14) no le quitan al asistente ni a la enfermera del
 * equipo lo que hoy pueden abrir.
 */
class AccesoConsultasEquipoSinPivoteTest extends AccesoConsultasTestCase
{
    private User $asistente;

    private User $enfermera;

    private Patient $sinPivote;

    private Consultation $consultaSinPivote;

    protected function setUp(): void
    {
        parent::setUp();
        $this->asistente = $this->usuario('asistente-a', 'Asistente', $this->orgA);
        $this->enfermera = $this->usuario('enfermera-a', 'Enfermería', $this->orgA);
        $this->alEquipoDe($this->medicaA, $this->asistente, $this->orgA);
        $this->alEquipoDe($this->medicaA, $this->enfermera, $this->orgA);

        // Paciente que dio de alta la médica principal, sin ninguna fila en doctor_patient.
        $this->sinPivote = Patient::factory()->create(['organization_id' => $this->orgA->id, 'created_by_user_id' => $this->medicaA->id]);
        $this->consultaSinPivote = $this->nuevaConsulta($this->medicaA, $this->doctorA, [], $this->sinPivote);
        ConsultationPrescription::create([
            'consultation_id' => $this->consultaSinPivote->id, 'medication' => 'Medicamento ficticio', 'dosage' => '1 tableta', 'frequency' => 'cada 8 horas',
        ]);
    }

    public static function lecturas(): array
    {
        return [
            'receta V1' => ['clinical.consultations.print-prescription', []],
            'receta V2' => ['v2.consultations.print-prescription', []],
            'orden de estudios' => ['clinical.consultations.print-study-order', []],
            'diagnósticos' => ['consultations.diagnoses.index', []],
            'multimedia' => ['consultations.media.index', []],
            'fotos' => ['clinical.consultations.photos.index', []],
            'formato de aseguradora' => ['clinical.consultations.insurance-form', ['insurer' => 'axa']],
            'lista de informes de aseguradora' => ['clinical.consultations.informes.index', []],
            'lista de informes médicos' => ['clinical.consultations.medical-reports.index', []],
        ];
    }

    #[DataProvider('lecturas')]
    public function test_el_asistente_del_equipo_sigue_abriendo_impresos_e_hijos_del_paciente_sin_pivotes(string $ruta, array $extra): void
    {
        $this->actingAs($this->asistente)
            ->get(route($ruta, ['consultation' => $this->consultaSinPivote] + $extra))
            ->assertOk();
    }

    #[DataProvider('lecturas')]
    public function test_la_enfermera_del_equipo_sigue_abriendo_impresos_e_hijos_del_paciente_sin_pivotes(string $ruta, array $extra): void
    {
        $this->actingAs($this->enfermera)
            ->get(route($ruta, ['consultation' => $this->consultaSinPivote] + $extra))
            ->assertOk();
    }

    public function test_el_asistente_sigue_descargando_informes_e_imprimiendo_el_informe_para_aseguradora(): void
    {
        PrescriptionTemplate::create([
            'user_id' => $this->asistente->id, 'type' => 'insurance_report', 'name' => 'Informe ficticio', 'is_active' => true, 'layout_data' => [],
        ]);
        $rel = 'informes-test/equipo-'.uniqid().'.pdf';
        @mkdir(dirname(storage_path('app/'.$rel)), 0775, true);
        file_put_contents(storage_path('app/'.$rel), '%PDF-1.4 sintetico');
        $informe = ConsultationInsuranceReport::create([
            'consultation_id' => $this->consultaSinPivote->id, 'user_id' => $this->medicaA->id,
            'aseguradora_key' => 'demo', 'aseguradora_name' => 'Demo', 'pdf_path' => $rel, 'pdf_filename' => 'informe.pdf',
        ]);

        $this->actingAs($this->asistente)->get(route('clinical.consultations.print-insurance-report', $this->consultaSinPivote))->assertOk();
        $this->actingAs($this->asistente)->get(route('clinical.consultations.informes.download', $informe))->assertOk();

        @unlink(storage_path('app/'.$rel));
    }

    public function test_quien_no_es_del_equipo_sigue_sin_abrirlos(): void
    {
        $otro = $this->usuario('asistente-c', 'Asistente', $this->orgA);

        $this->actingAs($otro)
            ->get(route('clinical.consultations.print-prescription', $this->consultaSinPivote))
            ->assertNotFound();
    }
}
