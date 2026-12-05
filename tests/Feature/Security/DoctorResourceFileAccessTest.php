<?php

namespace Tests\Feature\Security;

use App\Models\DoctorResource;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientResourceApplication;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Portal fase 1 (2026-11-09): los archivos de la biblioteca del médico (`doctor-resources/...`) se servían por
 * `/storage` a cualquier usuario con sesión, y `files.download` negaba al paciente al que se le compartieron.
 */
class DoctorResourceFileAccessTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $doctor;

    private Patient $patient;

    private User $patientUser;

    private StoredFile $file;

    private DoctorResource $resource;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        Storage::fake('public');
        foreach (['Super Admin', 'Administrador', 'Médico', 'Paciente'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutMiddleware(\App\Http\Middleware\EnsureLegalDocumentsAccepted::class);

        $this->org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $this->doctor = $this->userIn($this->org, 'Médico');
        [$this->patient, $this->patientUser] = $this->patientWithAccount($this->org, $this->doctor);

        $this->path = "doctor-resources/org_{$this->org->id}/user_{$this->doctor->id}/guia-de-cuidados.pdf";
        Storage::disk('public')->put($this->path, '%PDF-1.4 guia');
        $this->file = StoredFile::create(['uploaded_by_user_id' => $this->doctor->id, 'disk' => 'public', 'path' => $this->path,
            'original_name' => 'guia-de-cuidados.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 13]);
        $this->resource = DoctorResource::create(['user_id' => $this->doctor->id, 'organization_id' => $this->org->id,
            'name' => 'Guía de cuidados', 'category' => 'indication', 'file_id' => $this->file->id, 'is_active' => true]);
    }

    private function userIn(Organization $org, string $role): User
    {
        $u = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $org->id]);
        $u->assignRole($role);
        $u->organizations()->attach($org->id);

        return $u;
    }

    /** @return array{0: Patient, 1: User} */
    private function patientWithAccount(Organization $org, User $doctor): array
    {
        $account = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true,
            'current_organization_id' => $org->id, 'account_type' => User::ACCOUNT_PATIENT]);
        $account->assignRole('Paciente');
        $patient = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $doctor->id, 'user_id' => $account->id]);
        $patient->doctors()->attach($doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);

        return [$patient, $account];
    }

    private function share(Patient $patient): void
    {
        PatientResourceApplication::create(['patient_id' => $patient->id, 'doctor_resource_id' => $this->resource->id,
            'applied_by_user_id' => $this->doctor->id, 'applied_at' => now()]);
    }

    public function test_storage_ya_no_sirve_la_biblioteca_a_cualquier_usuario_con_sesion(): void
    {
        // Paciente del mismo médico al que NO se le compartió el recurso.
        $this->actingAs($this->patientUser)->get('/storage/'.$this->path)->assertNotFound();

        // Médico y paciente de otra organización.
        $otra = Organization::create(['name' => 'Otra', 'slug' => 'otra-'.uniqid(), 'status' => 'active']);
        $ajeno = $this->userIn($otra, 'Médico');
        $this->actingAs($ajeno)->get('/storage/'.$this->path)->assertNotFound();
        [, $pacienteAjeno] = $this->patientWithAccount($otra, $ajeno);
        $this->actingAs($pacienteAjeno)->get('/storage/'.$this->path)->assertNotFound();

        // Colega de la misma organización sin relación con el recurso.
        $this->actingAs($this->userIn($this->org, 'Médico'))->get('/storage/'.$this->path)->assertNotFound();
    }

    public function test_storage_sigue_sirviendo_al_medico_que_lo_subio_y_al_administrador_de_su_organizacion(): void
    {
        $this->actingAs($this->doctor)->get('/storage/'.$this->path)->assertOk();
        $this->actingAs($this->userIn($this->org, 'Administrador'))->get('/storage/'.$this->path)->assertOk();

        // Archivo de la carpeta del médico sin registro en stored_files: el dueño de la carpeta lo sigue viendo.
        $huerfano = "doctor-resources/org_{$this->org->id}/user_{$this->doctor->id}/sin-registro.pdf";
        Storage::disk('public')->put($huerfano, '%PDF-1.4');
        $this->actingAs($this->doctor)->get('/storage/'.$huerfano)->assertOk();
        $this->actingAs($this->patientUser)->get('/storage/'.$huerfano)->assertNotFound();
    }

    public function test_storage_sirve_el_recurso_al_paciente_destinatario_y_a_quien_ve_su_expediente(): void
    {
        $this->share($this->patient);

        $this->actingAs($this->patientUser)->get('/storage/'.$this->path)->assertOk();

        // Colega con acceso al expediente del paciente destinatario.
        $colega = $this->userIn($this->org, 'Médico');
        $this->actingAs($colega)->get('/storage/'.$this->path)->assertNotFound();
        $this->patient->doctors()->attach($colega->id, ['role' => 'consultant', 'access_granted_at' => now()]);
        $this->actingAs($colega)->get('/storage/'.$this->path)->assertOk();

        // Otro paciente del mismo médico sigue sin verlo.
        [, $otroPaciente] = $this->patientWithAccount($this->org, $this->doctor);
        $this->actingAs($otroPaciente)->get('/storage/'.$this->path)->assertNotFound();

        // Si el médico borra el recurso de su biblioteca, el paciente deja de verlo.
        $this->resource->delete();
        $this->actingAs($this->patientUser)->get('/storage/'.$this->path)->assertNotFound();
    }

    public function test_descarga_el_paciente_destinatario_y_nadie_mas(): void
    {
        $url = route('files.download', $this->file->id);

        $this->actingAs($this->patientUser)->get($url)->assertForbidden();

        $this->share($this->patient);
        $res = $this->actingAs($this->patientUser)->get($url);
        $res->assertOk();
        $this->assertStringContainsString('guia-de-cuidados.pdf', (string) $res->headers->get('Content-Disposition'));

        [, $otroPaciente] = $this->patientWithAccount($this->org, $this->doctor);
        $this->actingAs($otroPaciente)->get($url)->assertForbidden();

        $this->actingAs($this->doctor)->get($url)->assertOk();
    }

    public function test_descarga_de_un_archivo_que_no_es_recurso_sigue_siendo_solo_de_quien_lo_subio(): void
    {
        Storage::disk('public')->put('uploads/privado.pdf', '%PDF-1.4');
        $privado = StoredFile::create(['uploaded_by_user_id' => $this->doctor->id, 'disk' => 'public', 'path' => 'uploads/privado.pdf',
            'original_name' => 'privado.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 8]);
        $this->share($this->patient);

        $this->actingAs($this->patientUser)->get(route('files.download', $privado->id))->assertForbidden();
        $this->actingAs($this->userIn($this->org, 'Administrador'))->get(route('files.download', $privado->id))->assertForbidden();
        $this->actingAs($this->doctor)->get(route('files.download', $privado->id))->assertOk();

        // Ver metadatos y borrar siguen siendo solo de quien lo subió, también para recursos compartidos.
        $this->actingAs($this->patientUser)->get(route('files.show', $this->file->id))->assertForbidden();
        $this->actingAs($this->patientUser)->delete(route('files.destroy', $this->file->id))->assertForbidden();
        $this->assertNotNull($this->file->fresh());
    }
}
