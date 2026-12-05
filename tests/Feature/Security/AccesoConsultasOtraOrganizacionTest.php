<?php

namespace Tests\Feature\Security;

use App\Models\ConsultationImage;
use App\Models\PatientShare;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * H10 (verificación de acceso a consultas, 2026-11-28): DoctorPatientScope deja pasar a Administrador sin filtro de
 * establecimiento (app/Models/Scopes/DoctorPatientScope.php:47) y el rol de Spatie es global, así que donde el
 * controlador no compara el establecimiento, el Administrador de otra organización (o un médico de otra organización
 * con pivote al paciente) llegaba a las fotos, al formato de aseguradora y a los enlaces compartidos del paciente.
 * Se cierra en las rutas; el filtro en el alcance queda como recomendación (la tabla appointments no tiene
 * organization_id y el alcance cubre seis modelos).
 */
class AccesoConsultasOtraOrganizacionTest extends AccesoConsultasTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Notification::fake();
    }

    private function foto(): ConsultationImage
    {
        $ruta = "clinical_photos/{$this->paciente->id}/foto-ficticia.jpg";
        Storage::disk('public')->put($ruta, 'jpeg-ficticio');

        return ConsultationImage::create(['consultation_id' => $this->consulta->id, 'path' => $ruta]);
    }

    private function compartir($usuario)
    {
        return $this->actingAs($usuario)->post(route('portal.patient-shares.store', $this->paciente), [
            'doctor_email' => 'externo@example.test', 'shared_categories' => ['diagnoses'],
        ]);
    }

    public function test_h10_administrador_de_otra_organizacion_no_toca_las_fotos_ni_el_formato(): void
    {
        Storage::fake('public');
        $foto = $this->foto();

        $this->actingAs($this->adminZ)
            ->getJson(route('clinical.consultations.photos.index', $this->consulta))
            ->assertNotFound();
        $this->actingAs($this->adminZ)
            ->postJson(route('clinical.consultations.photos.store', $this->consulta), ['image' => UploadedFile::fake()->image('x.jpg')])
            ->assertNotFound();
        $this->actingAs($this->adminZ)
            ->deleteJson(route('clinical.consultations.photos.destroy', [$this->consulta, $foto]))
            ->assertNotFound();
        $this->actingAs($this->adminZ)
            ->get(route('clinical.consultations.insurance-form', [$this->consulta, 'axa']))
            ->assertNotFound();

        $this->assertDatabaseCount('consultation_images', 1);
        Storage::disk('public')->assertExists($foto->path);
    }

    public function test_h10_medico_de_otra_organizacion_con_pivote_no_ve_las_fotos_ni_el_formato(): void
    {
        $this->paciente->doctors()->attach($this->medicoZ->id, ['role' => 'guest', 'access_granted_at' => now()]);

        $this->actingAs($this->medicoZ)
            ->getJson(route('clinical.consultations.photos.index', $this->consulta))
            ->assertNotFound();
        $this->actingAs($this->medicoZ)
            ->get(route('clinical.consultations.insurance-form', [$this->consulta, 'axa']))
            ->assertNotFound();
    }

    public function test_h10_administrador_de_otra_organizacion_no_comparte_ni_lista_ni_revoca_enlaces_del_paciente(): void
    {
        $this->compartir($this->adminZ)->assertForbidden();
        $this->actingAs($this->adminZ)
            ->postJson(route('portal.patient-shares.store', $this->paciente), ['doctor_email' => 'externo@example.test', 'shared_categories' => ['diagnoses']])
            ->assertForbidden()
            ->assertJsonPath('message', 'No puedes compartir el expediente de este paciente.');
        $this->actingAs($this->adminZ)->get(route('portal.patient-shares.index', $this->paciente))->assertForbidden();

        $this->assertDatabaseCount('patient_shares', 0);

        $this->compartir($this->medicaA)->assertSessionHasNoErrors();
        $share = PatientShare::query()->sole();

        $this->actingAs($this->adminZ)->delete(route('portal.patient-shares.revoke', $share))->assertForbidden();
        $this->assertNotSame('revoked', $share->fresh()->status);
    }

    public function test_h10_el_administrador_de_la_misma_organizacion_conserva_su_acceso(): void
    {
        $adminA = $this->usuario('admin-a', 'Administrador', $this->orgA);

        $this->actingAs($adminA)
            ->getJson(route('clinical.consultations.photos.index', $this->consulta))
            ->assertOk();
        $this->actingAs($adminA)
            ->get(route('clinical.consultations.insurance-form', [$this->consulta, 'axa']))
            ->assertOk();
        $this->compartir($adminA)->assertSessionHasNoErrors();
        $this->actingAs($adminA)->get(route('portal.patient-shares.index', $this->paciente))->assertOk();

        $this->assertDatabaseCount('patient_shares', 1);
    }
}
