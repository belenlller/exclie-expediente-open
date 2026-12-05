<?php

namespace Tests\Feature\PatientPortal;

use App\Models\BiosignalStudy;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\RadiologyReport;
use App\Models\RadiologyUpload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Sección "Imagen" del portal del paciente: solo salen informes de radiología FIRMADOS (nunca un borrador ni un
 * borrador de IA) y los datos se leen de las columnas reales del esquema. Datos ficticios.
 */
class PatientPortalRadiologyReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_paciente_solo_ve_informes_de_radiologia_firmados(): void
    {
        [$patient, $patientUser, $doctor] = $this->escenario();

        $this->informe($patient, ['status' => 'draft', 'findings_text' => 'BORRADOR-MANUAL-FICTICIO']);
        $this->informe($patient, [
            'status' => 'draft', 'generated_by' => 'ai', 'ai_model' => 'modelo-ficticio',
            'findings_text' => 'BORRADOR-IA-FICTICIO', 'impression_text' => 'IMPRESION-IA-FICTICIA',
        ]);
        $this->informe($patient, ['status' => 'reviewed', 'findings_text' => 'REVISADO-SIN-FIRMA-FICTICIO']);
        // Estado firmado pero sin sello de firma: tampoco sale.
        $this->informe($patient, ['status' => 'signed', 'findings_text' => 'FIRMADO-SIN-FECHA-FICTICIO']);
        $firmado = $this->informe($patient, [
            'status' => 'signed', 'signed_by_user_id' => $doctor->id, 'signed_at' => now()->subDay(),
            'modality' => 'CR', 'body_part' => 'Tórax',
            'findings_text' => 'HALLAZGOS-FIRMADOS-FICTICIOS', 'impression_text' => 'IMPRESION-FIRMADA-FICTICIA',
        ]);
        $enmendado = $this->informe($patient, [
            'status' => 'amended', 'signed_by_user_id' => $doctor->id, 'signed_at' => now()->subDays(2),
            'findings_text' => 'HALLAZGOS-ENMENDADOS-FICTICIOS',
        ]);

        $response = $this->actingAs($patientUser)->get(route('portal.index'));

        $response->assertOk();
        foreach (['BORRADOR-MANUAL-FICTICIO', 'BORRADOR-IA-FICTICIO', 'IMPRESION-IA-FICTICIA', 'REVISADO-SIN-FIRMA-FICTICIO', 'FIRMADO-SIN-FECHA-FICTICIO'] as $texto) {
            $response->assertDontSee($texto);
        }
        $response->assertInertia(fn (Assert $page) => $page
            ->component('V2/PatientPortal/Index')
            ->has('expediente.radiology_reports', 2)
            ->where('expediente.radiology_reports.0.id', $firmado->id)
            ->where('expediente.radiology_reports.0.title', 'CR · Tórax')
            ->where('expediente.radiology_reports.0.findings', 'HALLAZGOS-FIRMADOS-FICTICIOS')
            ->where('expediente.radiology_reports.0.impression', 'IMPRESION-FIRMADA-FICTICIA')
            ->where('expediente.radiology_reports.1.id', $enmendado->id)
            ->where('expediente.radiology_reports.1.findings', 'HALLAZGOS-ENMENDADOS-FICTICIOS')
        );
    }

    public function test_estudios_de_imagen_y_biosenales_se_leen_de_las_columnas_reales(): void
    {
        [$patient, $patientUser, $doctor] = $this->escenario();

        $carga = fn (array $extra) => RadiologyUpload::create(array_merge([
            'organization_id' => $patient->organization_id,
            'patient_id' => $patient->id,
            'uploaded_by_user_id' => $doctor->id,
            'upload_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'original_name' => 'estudio-ficticio.zip',
            'status' => RadiologyUpload::STATUS_COMPLETED,
        ], $extra));
        $completa = $carga(['studies_json' => [[
            'study_date' => '2026-10-01', 'modalities' => ['CT'], 'description' => 'TAC ficticia de abdomen',
            'pacs_url' => 'https://pacs.example.com/ENLACE-PACS-FICTICIO',
        ]]]);
        $carga(['status' => RadiologyUpload::STATUS_FAILED, 'original_name' => 'CARGA-FALLIDA-FICTICIA.zip']);

        $estudio = fn (array $extra) => BiosignalStudy::create(array_merge([
            'patient_id' => $patient->id,
            'organization_id' => $patient->organization_id,
            'file_type' => 'ecg',
            'specialty' => 'cardiologia',
            'original_filename' => 'trazo-ficticio.ecg',
            'disk' => 'local',
            'storage_path' => 'biosignals/trazo-ficticio.ecg',
            'status' => 'ready',
            'uploaded_by' => $doctor->id,
            'ai_evaluation' => ['model' => 'modelo-ficticio', 'summary' => 'EVALUACION-IA-FICTICIA'],
        ], $extra));
        $listo = $estudio([]);
        $estudio(['status' => 'failed', 'error_message' => 'ERROR-INTERNO-FICTICIO']);

        $response = $this->actingAs($patientUser)->get(route('portal.index'));

        $response->assertOk();
        foreach (['ENLACE-PACS-FICTICIO', 'CARGA-FALLIDA-FICTICIA', 'EVALUACION-IA-FICTICIA', 'ERROR-INTERNO-FICTICIO'] as $texto) {
            $response->assertDontSee($texto);
        }
        $response->assertInertia(fn (Assert $page) => $page
            ->has('expediente.radiology_uploads', 1)
            ->where('expediente.radiology_uploads.0.id', $completa->id)
            ->where('expediente.radiology_uploads.0.study_description', 'TAC ficticia de abdomen')
            ->where('expediente.radiology_uploads.0.modality', 'CT')
            ->where('expediente.radiology_uploads.0.study_date', '2026-10-01')
            ->has('expediente.biosignals', 1)
            ->where('expediente.biosignals.0.id', $listo->id)
            ->where('expediente.biosignals.0.study_type', 'Electrocardiograma')
        );
    }

    private function informe(Patient $patient, array $extra): RadiologyReport
    {
        return RadiologyReport::create(array_merge([
            'organization_id' => $patient->organization_id,
            'patient_id' => $patient->id,
            'generated_by' => 'manual',
            'status' => 'draft',
        ], $extra));
    }

    /** @return array{0: Patient, 1: User, 2: User} */
    private function escenario(): array
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        foreach (['Médico', 'Administrador', 'Super Admin', 'Paciente', 'admin'] as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }

        $organization = Organization::create([
            'name' => 'Demo Imagen Portal',
            'slug' => 'demo-imagen-portal',
            'status' => 'active',
        ]);

        $doctor = User::factory()->create([
            'email' => 'medico-imagen@example.com',
            'current_organization_id' => $organization->id,
        ]);
        $doctor->assignRole('Médico');

        $patientUser = User::factory()->create([
            'email' => 'paciente-imagen@example.com',
            'current_organization_id' => $organization->id,
            'is_active' => true,
            'password_changed_at' => now(),
        ]);
        $patientUser->assignRole('Paciente');

        $patient = Patient::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $patientUser->id,
        ]);

        return [$patient, $patientUser, $doctor];
    }
}
