<?php

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\ConsultationImage;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Verifica el accessor `ConsultationImage::url`:
 * - Paths `legacy/*` → ruta proxied `clinical.consultations.legacy-image`
 *   (autenticada, lee del disk `legacy_v1`).
 * - Paths modernos → `asset('storage/...')` directo (symlink public).
 *
 * Y verifica que el disk `legacy_v1` está registrado en config/filesystems.php
 * con driver `gcs` (no se valida acceso real al bucket en el test, ese es smoke
 * post-deploy).
 */
class LegacyImageRoutingTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $doctor;

    private Patient $patient;

    private Consultation $consultation;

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

        $this->doctor = User::factory()->create([
            'name' => 'Doctor Test',
            'email' => 'doctor@test.com',
            'current_organization_id' => $this->org->id,
        ]);
        $this->doctor->assignRole('Médico');

        $this->patient = Patient::factory()->create([
            'organization_id' => $this->org->id,
            'created_by_user_id' => $this->doctor->id,
        ]);
        $this->patient->doctors()->attach($this->doctor->id, [
            'role' => 'owner',
            'access_granted_at' => now(),
        ]);

        $this->consultation = Consultation::factory()->create([
            'organization_id' => $this->org->id,
            'patient_id' => $this->patient->id,
            'created_by_user_id' => $this->doctor->id,
            'consulted_at' => now(),
        ]);
    }

    public function test_legacy_path_genera_url_proxied_con_basename_y_consult_id(): void
    {
        $img = ConsultationImage::create([
            'consultation_id' => $this->consultation->id,
            'path' => 'legacy/6466981ec2da8.png',
            'notes' => 'image/png',
        ]);

        $url = $img->url;

        $this->assertStringContainsString(
            "/clinical/consultations/{$this->consultation->id}/legacy-image/6466981ec2da8.png",
            $url
        );
        $this->assertStringNotContainsString('/storage/legacy/', $url);
    }

    public function test_legacy_path_con_uuid_drive_id_tambien_va_a_ruta_proxied(): void
    {
        $img = ConsultationImage::create([
            'consultation_id' => $this->consultation->id,
            'path' => 'legacy/1kLncpn31W9cu2EhcdJPbVvIicr3CGV8H',
        ]);

        $url = $img->url;

        $this->assertStringContainsString(
            "/clinical/consultations/{$this->consultation->id}/legacy-image/1kLncpn31W9cu2EhcdJPbVvIicr3CGV8H",
            $url
        );
    }

    public function test_path_moderno_no_cambia_devuelve_asset_storage(): void
    {
        $img = ConsultationImage::create([
            'consultation_id' => $this->consultation->id,
            'path' => 'clinical_photos/12/abc123.png',
        ]);

        $url = $img->url;

        $this->assertStringContainsString('/storage/clinical_photos/12/abc123.png', $url);
        $this->assertStringNotContainsString('/clinical/consultations/', $url);
        $this->assertStringNotContainsString('legacy-image', $url);
    }

    public function test_thumbnail_url_sigue_misma_logica_que_url(): void
    {
        $legacy = ConsultationImage::create([
            'consultation_id' => $this->consultation->id,
            'path' => 'legacy/abc.jpg',
        ]);
        $modern = ConsultationImage::create([
            'consultation_id' => $this->consultation->id,
            'path' => 'clinical_photos/12/foo.jpg',
        ]);

        $this->assertSame($legacy->url, $legacy->thumbnail_url);
        $this->assertSame($modern->url, $modern->thumbnail_url);
        $this->assertStringContainsString('legacy-image/abc.jpg', $legacy->thumbnail_url);
        $this->assertStringContainsString('/storage/clinical_photos/', $modern->thumbnail_url);
    }

    public function test_disk_legacy_v1_esta_registrado_con_driver_gcs(): void
    {
        $disks = config('filesystems.disks');

        $this->assertArrayHasKey('legacy_v1', $disks, 'config/filesystems.php debe declarar disk legacy_v1');
        $this->assertSame('gcs', $disks['legacy_v1']['driver']);
        $this->assertSame('bucket-de-la-instalacion', $disks['legacy_v1']['bucket']);
        $this->assertSame('legacy-v1/', $disks['legacy_v1']['path_prefix']);
    }

    public function test_path_sin_extension_pero_legacy_drive_filename_con_extension_usa_drive_filename(): void
    {
        // Caso real paciente 5669: path='legacy/<UUID>' sin ext, drive_filename='<UUID>.png' con ext.
        // Sin el fix, el accessor usaba basename(path) -> URL sin ext -> controller buscaba
        // driveg/<UUID> que no existe. Ahora debe preferir legacy_drive_filename.
        $consult = Consultation::factory()->create([
            'organization_id' => $this->org->id,
            'patient_id' => $this->patient->id,
            'created_by_user_id' => $this->doctor->id,
            'consulted_at' => now(),
        ]);
        $img = ConsultationImage::create([
            'consultation_id' => $consult->id,
            'path' => 'legacy/6DCD00E6-CFAD-4191-92BF-CD4ABF7BF78F',
            'legacy_drive_filename' => '6DCD00E6-CFAD-4191-92BF-CD4ABF7BF78F.png',
        ]);

        $url = $img->url;

        $this->assertStringContainsString(
            "/clinical/consultations/{$consult->id}/legacy-image/6DCD00E6-CFAD-4191-92BF-CD4ABF7BF78F.png",
            $url,
            'Debe usar legacy_drive_filename (con ext) en vez de basename(path) (sin ext)'
        );
    }

    public function test_caso_dsc_path_sin_extension_drive_filename_con_extension(): void
    {
        // Caso DSC*: paths estilo legacy/DSC09785 con drive_filename DSC09785.jpg.
        $consult = Consultation::factory()->create([
            'organization_id' => $this->org->id,
            'patient_id' => $this->patient->id,
            'created_by_user_id' => $this->doctor->id,
            'consulted_at' => now(),
        ]);
        $img = ConsultationImage::create([
            'consultation_id' => $consult->id,
            'path' => 'legacy/DSC09785',
            'legacy_drive_filename' => 'DSC09785.jpg',
        ]);

        $this->assertStringContainsString('legacy-image/DSC09785.jpg', $img->url);
    }

    public function test_path_con_extension_se_respeta_aunque_drive_filename_tambien_la_tenga(): void
    {
        // Caso normal post-A3: path ya tiene ext (legacy/63f7f68f05679.PNG).
        // legacy_drive_filename típicamente es igual. El fix no debe romper este caso.
        $consult = Consultation::factory()->create([
            'organization_id' => $this->org->id,
            'patient_id' => $this->patient->id,
            'created_by_user_id' => $this->doctor->id,
            'consulted_at' => now(),
        ]);
        $img = ConsultationImage::create([
            'consultation_id' => $consult->id,
            'path' => 'legacy/63f7f68f05679.PNG',
            'legacy_drive_filename' => '63f7f68f05679.PNG',
        ]);

        $this->assertStringContainsString('legacy-image/63f7f68f05679.PNG', $img->url);
    }

    public function test_huerfano_real_sin_extension_en_ningun_lado_sigue_devolviendo_url_sin_ext(): void
    {
        // Drive ID puro sin extensión (ni en path ni en drive_filename) — ~20k huérfanos reales.
        // El controller responderá 404 al hacer Storage::exists, frontend muestra placeholder.
        $consult = Consultation::factory()->create([
            'organization_id' => $this->org->id,
            'patient_id' => $this->patient->id,
            'created_by_user_id' => $this->doctor->id,
            'consulted_at' => now(),
        ]);
        $img = ConsultationImage::create([
            'consultation_id' => $consult->id,
            'path' => 'legacy/1kLncpn31W9cu2EhcdJPbVvIicr3CGV8H',
            'legacy_drive_filename' => '1kLncpn31W9cu2EhcdJPbVvIicr3CGV8H',
        ]);

        $this->assertStringContainsString(
            'legacy-image/1kLncpn31W9cu2EhcdJPbVvIicr3CGV8H',
            $img->url
        );
    }

    public function test_legacy_drive_filename_null_fallback_a_basename_path(): void
    {
        // Edge: legacy_drive_filename podría no estar poblado en algunas filas
        // (ej. uploads modernos que no son legacy). Fallback a basename(path).
        $consult = Consultation::factory()->create([
            'organization_id' => $this->org->id,
            'patient_id' => $this->patient->id,
            'created_by_user_id' => $this->doctor->id,
            'consulted_at' => now(),
        ]);
        $img = ConsultationImage::create([
            'consultation_id' => $consult->id,
            'path' => 'legacy/foo.png',
            'legacy_drive_filename' => null,
        ]);

        $this->assertStringContainsString('legacy-image/foo.png', $img->url);
    }

    public function test_path_basename_protege_contra_path_traversal(): void
    {
        // Si llegara un path malicioso `legacy/../../etc/passwd`,
        // basename() debe extraer sólo el nombre final.
        $img = ConsultationImage::create([
            'consultation_id' => $this->consultation->id,
            'path' => 'legacy/../../../etc/passwd',
        ]);

        $url = $img->url;

        $this->assertStringNotContainsString('..', $url);
        $this->assertStringContainsString('/legacy-image/passwd', $url);
    }
}
