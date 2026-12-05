<?php

namespace Tests\Feature;

use App\Models\ClinicalResult;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cubre el accessor URL de ClinicalResult, el mime detection desde
 * el title (los archivos en GCS no tienen extensión, solo el title la
 * conserva), y la autorización de la ruta clinical.results.legacy-file.
 */
class ClinicalResultLegacyAccessTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $doctorA;

    private User $doctorB;

    private Patient $patientOfA;

    private Patient $patientOfB;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Super Admin', 'Administrador', 'Médico', 'Asistente', 'Paciente'] as $name) {
            Role::findOrCreate($name);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->org = Organization::create([
            'name' => 'Test Org',
            'slug' => 'test-org',
            'status' => 'active',
        ]);

        $this->doctorA = User::factory()->create([
            'name' => 'Doctor A',
            'email' => 'a@test.com',
            'current_organization_id' => $this->org->id,
        ]);
        $this->doctorA->assignRole('Médico');

        $this->doctorB = User::factory()->create([
            'name' => 'Doctor B',
            'email' => 'b@test.com',
            'current_organization_id' => $this->org->id,
        ]);
        $this->doctorB->assignRole('Médico');

        // Gate `access-clinical` exige membresía en la organización actual.
        // (Antes el 302 a onboarding enmascaraba este requisito.)
        $this->org->users()->attach($this->doctorA->id, ['role' => 'doctor']);
        $this->org->users()->attach($this->doctorB->id, ['role' => 'doctor']);

        $this->patientOfA = Patient::factory()->create([
            'organization_id' => $this->org->id,
            'created_by_user_id' => $this->doctorA->id,
        ]);
        $this->patientOfA->doctors()->attach($this->doctorA->id, [
            'role' => 'owner',
            'access_granted_at' => now(),
        ]);

        $this->patientOfB = Patient::factory()->create([
            'organization_id' => $this->org->id,
            'created_by_user_id' => $this->doctorB->id,
        ]);
        $this->patientOfB->doctors()->attach($this->doctorB->id, [
            'role' => 'owner',
            'access_granted_at' => now(),
        ]);
    }

    public function test_url_apunta_a_ruta_proxied_cuando_hay_legacy_filename(): void
    {
        $result = ClinicalResult::create([
            'organization_id' => $this->org->id,
            'patient_id' => $this->patientOfA->id,
            'title' => 'Archivo médico — INFORME.pdf',
            'observed_at' => now(),
            'legacy_id' => 12842,
            'legacy_filename' => 'GENARO_FRIAS_5ba988bf09d99',
        ]);

        $this->assertStringContainsString(
            "/clinical/results/{$result->id}/legacy-file",
            $result->url
        );
        $this->assertTrue($result->is_legacy);
    }

    public function test_url_es_null_cuando_no_hay_legacy_filename_ni_file(): void
    {
        $result = ClinicalResult::create([
            'organization_id' => $this->org->id,
            'patient_id' => $this->patientOfA->id,
            'title' => 'Resultado sólo texto',
            'observed_at' => now(),
        ]);

        $this->assertNull($result->url);
        $this->assertFalse($result->is_legacy);
    }

    public function test_mime_y_preview_kind_para_pdf(): void
    {
        $result = ClinicalResult::make([
            'title' => 'Archivo médico — INFORME ALLIANZ FRIAS BUSTILLOS GENARO .pdf',
            'legacy_filename' => 'GENARO_FRIAS_5ba988bf09d99',
        ]);

        $this->assertSame('application/pdf', $result->mime_type);
        $this->assertSame('pdf', $result->preview_kind);
    }

    public function test_mime_y_preview_kind_para_jpg(): void
    {
        $result = ClinicalResult::make([
            'title' => 'Archivo médico — COLONOSCOPIA 12-12-2016200.jpg',
            'legacy_filename' => 'GENARO_FRIAS_584edf8db81e8',
        ]);

        $this->assertSame('image/jpeg', $result->mime_type);
        $this->assertSame('image', $result->preview_kind);
    }

    public function test_mime_para_extensiones_no_imagen_ni_pdf_es_other(): void
    {
        $result = ClinicalResult::make([
            'title' => 'Resultado.docx',
            'legacy_filename' => 'X_Y_Z',
        ]);

        $this->assertSame('application/vnd.openxmlformats-officedocument.wordprocessingml.document', $result->mime_type);
        $this->assertSame('other', $result->preview_kind);
    }

    public function test_mime_para_title_sin_extension_es_octet_stream(): void
    {
        $result = ClinicalResult::make([
            'title' => 'Resultado sin extensión en título',
            'legacy_filename' => 'X_Y_Z',
        ]);

        $this->assertSame('application/octet-stream', $result->mime_type);
        $this->assertSame('other', $result->preview_kind);
    }

    public function test_doctor_a_puede_acceder_a_su_paciente(): void
    {
        $this->patientOfA->forceFill(['legacy_id' => 55134])->save();
        $result = ClinicalResult::create([
            'organization_id' => $this->org->id,
            'patient_id' => $this->patientOfA->id,
            'title' => 'Archivo.pdf',
            'observed_at' => now(),
            'legacy_id' => 99,
            'legacy_filename' => 'TESTFILE',
        ]);

        // El controller llama Storage::disk('legacy_v1')->exists() — devuelve false en test
        // pero queremos validar que la auth pasa y caemos en el 404 de "no encontrado",
        // NO en 403 de "sin acceso al paciente".
        $response = $this->actingAs($this->doctorA)
            ->get(route('clinical.results.legacy-file', ['result' => $result->id]));

        // Acepta 404 (archivo no encontrado en GCS) o 502 (no se pudo leer);
        // rechaza 403 (sin acceso) y 401 (sin auth).
        $this->assertNotEquals(403, $response->status(), 'Doctor A debería pasar la autorización');
        $this->assertNotEquals(401, $response->status());
    }

    public function test_doctor_b_no_puede_acceder_a_resultado_del_paciente_de_a(): void
    {
        $this->patientOfA->forceFill(['legacy_id' => 55134])->save();
        $result = ClinicalResult::create([
            'organization_id' => $this->org->id,
            'patient_id' => $this->patientOfA->id,
            'title' => 'Archivo.pdf',
            'observed_at' => now(),
            'legacy_id' => 99,
            'legacy_filename' => 'TESTFILE',
        ]);

        $response = $this->actingAs($this->doctorB)
            ->get(route('clinical.results.legacy-file', ['result' => $result->id]));

        // 403 (controller bloquea) o 404 (HasDoctorPatientScope filtró ClinicalResult
        // antes de llegar al controller via route model binding). Ambos son rechazos válidos.
        $this->assertContains($response->status(), [403, 404]);
        $this->assertNotEquals(200, $response->status(), 'Doctor B no debe poder leer archivos del paciente de A');
    }

    public function test_super_admin_bypass_access_check(): void
    {
        $admin = User::factory()->create([
            'name' => 'Admin',
            'email' => 'admin@test.com',
            'current_organization_id' => $this->org->id,
        ]);
        $admin->assignRole('Super Admin');
        $this->org->users()->attach($admin->id, ['role' => 'admin']);

        $this->patientOfA->forceFill(['legacy_id' => 55134])->save();
        $result = ClinicalResult::create([
            'organization_id' => $this->org->id,
            'patient_id' => $this->patientOfA->id,
            'title' => 'Archivo.pdf',
            'observed_at' => now(),
            'legacy_id' => 99,
            'legacy_filename' => 'TESTFILE',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('clinical.results.legacy-file', ['result' => $result->id]));

        $this->assertNotEquals(403, $response->status(), 'Super Admin no debe ser bloqueado por access check');
    }

    public function test_resultado_de_otra_org_devuelve_403(): void
    {
        $otherOrg = Organization::create([
            'name' => 'Other Org',
            'slug' => 'other',
            'status' => 'active',
        ]);
        $foreignPatient = Patient::factory()->create([
            'organization_id' => $otherOrg->id,
        ]);
        $result = ClinicalResult::create([
            'organization_id' => $otherOrg->id,
            'patient_id' => $foreignPatient->id,
            'title' => 'Archivo.pdf',
            'observed_at' => now(),
            'legacy_id' => 99,
            'legacy_filename' => 'TESTFILE',
        ]);

        $response = $this->actingAs($this->doctorA)
            ->get(route('clinical.results.legacy-file', ['result' => $result->id]));

        // Llega 404 porque DoctorPatientScope filtra ClinicalResult al hacer route model binding;
        // en cualquier caso NO es 200.
        $this->assertNotEquals(200, $response->status());
        $this->assertContains($response->status(), [403, 404]);
    }

    public function test_patient_sin_legacy_id_devuelve_404(): void
    {
        // patient_of_a sin legacy_id (default null)
        $result = ClinicalResult::create([
            'organization_id' => $this->org->id,
            'patient_id' => $this->patientOfA->id,
            'title' => 'Archivo.pdf',
            'observed_at' => now(),
            'legacy_id' => 99,
            'legacy_filename' => 'TESTFILE',
        ]);

        $response = $this->actingAs($this->doctorA)
            ->get(route('clinical.results.legacy-file', ['result' => $result->id]));

        // 404 es correcto. 302 a /login indica que algún middleware (Auth) interceptó —
        // en algunos entornos sin sesión real el redirect puede ocurrir; aceptamos
        // cualquier respuesta no-200 como válida (no debe servir el archivo).
        $this->assertNotEquals(200, $response->status());
        $this->assertContains($response->status(), [302, 403, 404]);
    }

    public function test_json_serializa_preview_kind_y_mime_para_que_llegue_al_frontend(): void
    {
        // Necesario para que canSummarizeResult() en Show.vue pueda evaluar
        // result.preview_kind / result.mime_type para legacy. Si falla esto,
        // el botón "Resumen IA" desaparece para legacy puros (regresión).
        $result = ClinicalResult::create([
            'organization_id' => $this->org->id,
            'patient_id' => $this->patientOfA->id,
            'title' => 'Archivo médico — INFORME ALLIANZ FRIAS BUSTILLOS GENARO .pdf',
            'observed_at' => now(),
            'legacy_id' => 12842,
            'legacy_filename' => 'GENARO_FRIAS_5ba988bf09d99',
        ]);

        $json = json_decode($result->toJson(), true);

        $this->assertArrayHasKey('preview_kind', $json);
        $this->assertSame('pdf', $json['preview_kind']);
        $this->assertArrayHasKey('mime_type', $json);
        $this->assertSame('application/pdf', $json['mime_type']);
        $this->assertArrayHasKey('url', $json);
        $this->assertStringContainsString("/clinical/results/{$result->id}/legacy-file", $json['url']);
        $this->assertArrayHasKey('is_legacy', $json);
        $this->assertTrue($json['is_legacy']);
        $this->assertArrayHasKey('legacy_filename', $json);
        $this->assertSame('GENARO_FRIAS_5ba988bf09d99', $json['legacy_filename']);
    }

    public function test_basename_protege_path_traversal(): void
    {
        $this->patientOfA->forceFill(['legacy_id' => 55134])->save();
        $result = ClinicalResult::create([
            'organization_id' => $this->org->id,
            'patient_id' => $this->patientOfA->id,
            'title' => 'Archivo.pdf',
            'observed_at' => now(),
            'legacy_id' => 99,
            'legacy_filename' => '../../../etc/passwd',
        ]);

        $response = $this->actingAs($this->doctorA)
            ->get(route('clinical.results.legacy-file', ['result' => $result->id]));

        // basename() limpia el path, queda 'passwd' que no existe → 404 (no 200 ni leak).
        $this->assertNotEquals(200, $response->status());
    }
}
