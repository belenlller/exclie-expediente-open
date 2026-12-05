<?php

namespace Tests\Feature\Security;

use App\Models\ClinicalResult;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Verificación «HTML sin sanear» del 2026-11-28, punto del SVG: /storage/{path} entregaba en línea cualquier image/*,
 * también image/svg+xml. Un SVG es un documento que ejecuta script y se abría con la sesión del médico en el mismo
 * origen. Un resultado clínico acepta cualquier tipo de archivo y conserva la extensión del cliente. Ahora el SVG (y
 * todo lo que no sea imagen rasterizada o PDF) se baja como adjunto, como ya hace PortalLabResultFileController.
 */
class ArchivoSvgNoSeSirveEnLineaTest extends TestCase
{
    use RefreshDatabase;

    private const SVG = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><script>alert(document.domain)</script></svg>';

    private User $doctor;

    private Organization $org;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        Storage::fake('public');
        foreach (['Super Admin', 'Administrador', 'Médico', 'Paciente'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $this->doctor = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
        $this->doctor->assignRole('Médico');
        $this->doctor->organizations()->attach($this->org->id);
        $this->patient = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id]);
        $this->patient->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);
    }

    private function resultado(string $path, string $contenido): void
    {
        Storage::disk('public')->put($path, $contenido);
        $stored = StoredFile::create(['uploaded_by_user_id' => $this->doctor->id, 'disk' => 'public', 'path' => $path,
            'original_name' => basename($path), 'mime_type' => 'application/octet-stream', 'size_bytes' => strlen($contenido)]);
        ClinicalResult::create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'title' => 'Resultado ficticio',
            'file_id' => $stored->id, 'created_by_user_id' => $this->doctor->id]);
    }

    private function disposicion(string $path): string
    {
        $res = $this->actingAs($this->doctor)->get('/storage/'.$path);
        $res->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        return (string) $res->headers->get('Content-Disposition');
    }

    public function test_un_svg_nunca_se_sirve_en_linea(): void
    {
        $this->resultado('clinical-results/estudio.svg', self::SVG);

        $res = $this->actingAs($this->doctor)->get('/storage/clinical-results/estudio.svg');

        $res->assertOk();
        $this->assertStringStartsWith('image/svg', (string) $res->headers->get('Content-Type'), 'el tipo se detecta por contenido');
        $this->assertStringStartsWith('attachment', (string) $res->headers->get('Content-Disposition'));
    }

    public function test_un_svg_con_extension_de_imagen_tampoco(): void
    {
        $this->resultado('clinical-results/estudio.png', self::SVG);

        $this->assertStringStartsWith('attachment', $this->disposicion('clinical-results/estudio.png'));
    }

    public function test_las_imagenes_rasterizadas_y_los_pdf_siguen_en_linea(): void
    {
        $im = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($im);
        $png = (string) ob_get_clean();
        $this->resultado('clinical-results/placa.png', $png);
        $this->resultado('clinical-results/lab.pdf', '%PDF-1.4');

        $this->assertStringStartsWith('inline', $this->disposicion('clinical-results/placa.png'));
        $this->assertStringStartsWith('inline', $this->disposicion('clinical-results/lab.pdf'));
    }

    public function test_html_subido_como_resultado_se_baja(): void
    {
        $this->resultado('clinical-results/nota.html', '<html><body><script>alert(1)</script></body></html>');

        $this->assertStringStartsWith('attachment', $this->disposicion('clinical-results/nota.html'));
    }
}
