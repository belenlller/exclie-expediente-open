<?php

namespace Tests\Feature\Security;

use App\Domain\Privacy\Services\RecordAccessTimeline;
use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\ConsultationInsuranceReport;
use App\Models\ConsultationPrescription;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PrescriptionTemplate;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * M-005 (SGSI A.8.15 / NOM-004 trazabilidad): imprimir o descargar un documento clínico es una lectura
 * del expediente que sale del sistema en papel o PDF. Antes de 2026-11-09 solo se registraba abrir el
 * expediente o la nota; la receta, la orden de estudios, el informe para aseguradora y el resultado
 * clínico salían sin rastro en patient_record_views.
 */
class BitacoraImpresionDescargaTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private Organization $org;

    private Patient $patient;

    private Consultation $consultation;

    /** @var list<string> */
    private array $tmpFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Super Admin', 'Administrador', 'Médico', 'Asistente', 'Paciente'] as $name) {
            Role::findOrCreate($name);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->org = Organization::create(['name' => 'Org', 'slug' => 'org-bitacora', 'status' => 'active']);
        $this->doctor = $this->makeDoctor($this->org);

        $this->patient = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id]);
        $this->patient->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);

        $doctorRow = Doctor::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->doctor->id]);

        $this->consultation = Consultation::factory()->create([
            'organization_id' => $this->org->id,
            'patient_id' => $this->patient->id,
            'doctor_id' => $doctorRow->id,
            'created_by_user_id' => $this->doctor->id,
        ]);
        ConsultationPrescription::create([
            'consultation_id' => $this->consultation->id, 'medication' => 'PARACETAMOL 500 MG', 'dosage' => '1 tableta', 'frequency' => 'cada 8 horas',
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->tmpFiles as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
        parent::tearDown();
    }

    private function makeDoctor(Organization $org): User
    {
        $u = User::factory()->create([
            'current_organization_id' => $org->id, 'is_onboarding_complete' => true, 'is_active' => true,
        ]);
        $u->assignRole('Médico');
        $u->organizations()->attach($org->id);

        return $u;
    }

    private function assertLogged(string $action, int $times = 1): void
    {
        $this->assertDatabaseCount('patient_record_views', $times);
        $this->assertDatabaseHas('patient_record_views', [
            'patient_id' => $this->patient->id,
            'user_id' => $this->doctor->id,
            'organization_id' => $this->org->id,
            'action' => $action,
        ]);
    }

    public function test_imprimir_receta_queda_en_la_bitacora(): void
    {
        $this->actingAs($this->doctor)
            ->get(route('clinical.consultations.print-prescription', $this->consultation))
            ->assertOk();

        $this->assertLogged('print_prescription');
    }

    public function test_imprimir_orden_de_estudios_queda_en_la_bitacora(): void
    {
        $this->actingAs($this->doctor)
            ->get(route('clinical.consultations.print-study-order', $this->consultation))
            ->assertOk();

        $this->assertLogged('print_study_order');
    }

    public function test_imprimir_informe_para_aseguradora_queda_en_la_bitacora(): void
    {
        PrescriptionTemplate::create([
            'user_id' => $this->doctor->id, 'type' => 'insurance_report', 'name' => 'Informe', 'is_active' => true, 'layout_data' => [],
        ]);

        $this->actingAs($this->doctor)
            ->get(route('clinical.consultations.print-insurance-report', $this->consultation))
            ->assertOk();

        $this->assertLogged('print_insurance_report');
    }

    public function test_informe_sin_plantilla_no_imprime_ni_deja_rastro(): void
    {
        $this->actingAs($this->doctor)
            ->get(route('clinical.consultations.print-insurance-report', $this->consultation))
            ->assertRedirect();

        $this->assertDatabaseCount('patient_record_views', 0);
    }

    public function test_descargar_resultado_clinico_queda_en_la_bitacora(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('results/demo.pdf', '%PDF-1.4 sintetico');
        $file = StoredFile::create([
            'uploaded_by_user_id' => $this->doctor->id, 'disk' => 'public', 'path' => 'results/demo.pdf',
            'original_name' => 'demo.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 18,
        ]);
        $result = ClinicalResult::factory()->create([
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'file_id' => $file->id, 'created_by_user_id' => $this->doctor->id,
        ]);

        $this->actingAs($this->doctor)
            ->get(route('clinical.results.download', $result))
            ->assertOk();

        $this->assertLogged('download_clinical_result');
    }

    public function test_descargar_informe_para_aseguradora_queda_en_la_bitacora(): void
    {
        $rel = 'informes-test/bitacora-'.uniqid().'.pdf';
        $full = storage_path('app/'.$rel);
        @mkdir(dirname($full), 0775, true);
        file_put_contents($full, '%PDF-1.4 sintetico');
        $this->tmpFiles[] = $full;

        $report = ConsultationInsuranceReport::create([
            'consultation_id' => $this->consultation->id, 'user_id' => $this->doctor->id,
            'aseguradora_key' => 'demo', 'aseguradora_name' => 'Demo', 'pdf_path' => $rel, 'pdf_filename' => 'informe.pdf',
        ]);

        $this->actingAs($this->doctor)
            ->get(route('clinical.consultations.informes.download', $report))
            ->assertOk();

        $this->assertLogged('download_insurance_report');
    }

    public function test_impresion_rechazada_por_otra_organizacion_no_deja_rastro(): void
    {
        $otherOrg = Organization::create(['name' => 'Otra', 'slug' => 'otra-bitacora', 'status' => 'active']);
        $outsider = $this->makeDoctor($otherOrg);

        $this->actingAs($outsider)
            ->get(route('clinical.consultations.print-prescription', $this->consultation))
            ->assertNotFound();

        $this->assertDatabaseCount('patient_record_views', 0);
    }

    public function test_quien_vio_mi_expediente_nombra_la_impresion(): void
    {
        $this->actingAs($this->doctor)
            ->get(route('clinical.consultations.print-prescription', $this->consultation))
            ->assertOk();

        $timeline = app(RecordAccessTimeline::class)->forPatient($this->patient->fresh());

        $this->assertSame('Imprimió una receta', $timeline['views'][0]['action'] ?? null);
    }
}
