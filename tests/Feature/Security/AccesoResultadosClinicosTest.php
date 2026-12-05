<?php

namespace Tests\Feature\Security;

use App\Models\ClinicalResult;
use App\Models\Patient;
use App\Models\StoredFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Resultados clínicos (defecto del 2026-11-29). Datos ficticios. ClinicalResultController::update y ::destroy no
 * comparaban establecimiento ni paciente, y DoctorPatientScope deja pasar a Administrador y Super Admin sin filtro
 * (app/Models/Scopes/DoctorPatientScope.php:47): el Administrador de otra organización, o un médico de otra
 * organización con pivote al paciente, cambiaba o borraba el resultado y su archivo. store aceptaba cualquier
 * patient_id y cualquier consultation_id que existieran. Regla: la de todo el expediente, paciente del
 * establecimiento actual y visible (ConsultationAccessGuard::patientIsVisible).
 */
class AccesoResultadosClinicosTest extends AccesoConsultasTestCase
{
    private ClinicalResult $resultado;

    private StoredFile $archivo;

    private Patient $pacienteZ;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $ruta = 'clinical-results/resultado-ficticio.pdf';
        Storage::disk('public')->put($ruta, 'pdf-ficticio');
        $this->archivo = StoredFile::create([
            'uploaded_by_user_id' => $this->medicaA->id, 'disk' => 'public', 'path' => $ruta,
            'original_name' => 'resultado-ficticio.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 12,
        ]);
        $this->resultado = ClinicalResult::create([
            'organization_id' => $this->orgA->id, 'patient_id' => $this->paciente->id, 'created_by_user_id' => $this->medicaA->id,
            'title' => 'TITULO-ORIGINAL', 'result_text' => 'TEXTO-ORIGINAL', 'observed_at' => '2026-11-20 09:00:00',
            'file_id' => $this->archivo->id,
        ]);

        $this->pacienteZ = Patient::factory()->create(['organization_id' => $this->orgZ->id, 'created_by_user_id' => $this->medicoZ->id]);
        $this->pacienteZ->doctors()->attach($this->medicoZ->id, ['role' => 'owner', 'access_granted_at' => now()]);
    }

    private function datos(array $cambios = []): array
    {
        return $cambios + [
            'patient_id' => $this->paciente->id, 'title' => 'TITULO-CAMBIADO', 'result_text' => 'TEXTO-CAMBIADO',
            'observed_at' => '2026-11-21 09:00:00',
        ];
    }

    private function assertIntacto(): void
    {
        // Sin alcances globales también trae las filas en papelera.
        $r = ClinicalResult::withoutGlobalScopes()->findOrFail($this->resultado->id);
        $this->assertNull($r->deleted_at);
        $this->assertSame('TITULO-ORIGINAL', $r->title);
        $this->assertSame((int) $this->paciente->id, (int) $r->patient_id);
        $this->assertSame((int) $this->archivo->id, (int) $r->file_id);
        $this->assertNotNull(StoredFile::find($this->archivo->id));
        Storage::disk('public')->assertExists($this->archivo->path);
    }

    public function test_administrador_de_otra_organizacion_no_edita_ni_borra_el_resultado(): void
    {
        $this->actingAs($this->adminZ)
            ->put(route('clinical.results.update', $this->resultado), $this->datos())
            ->assertNotFound();
        $this->actingAs($this->adminZ)
            ->put(route('clinical.results.update', $this->resultado), $this->datos(['file' => UploadedFile::fake()->create('otro.pdf', 5, 'application/pdf')]))
            ->assertNotFound();
        $this->actingAs($this->adminZ)
            ->delete(route('clinical.results.destroy', $this->resultado))
            ->assertNotFound();

        $this->assertIntacto();
    }

    public function test_super_admin_parado_en_otra_organizacion_no_edita_ni_borra(): void
    {
        $superZ = $this->usuario('super-z', 'Super Admin', $this->orgZ);

        $this->actingAs($superZ)->put(route('clinical.results.update', $this->resultado), $this->datos())->assertNotFound();
        $this->actingAs($superZ)->delete(route('clinical.results.destroy', $this->resultado))->assertNotFound();

        $this->assertIntacto();
    }

    public function test_medico_de_otra_organizacion_con_pivote_no_edita_ni_borra(): void
    {
        $this->paciente->doctors()->attach($this->medicoZ->id, ['role' => 'guest', 'access_granted_at' => now()]);

        $this->actingAs($this->medicoZ)->put(route('clinical.results.update', $this->resultado), $this->datos())->assertNotFound();
        $this->actingAs($this->medicoZ)->delete(route('clinical.results.destroy', $this->resultado))->assertNotFound();

        $this->assertIntacto();
    }

    public function test_un_resultado_no_se_pasa_a_un_paciente_de_otra_organizacion(): void
    {
        $this->actingAs($this->medicaA)
            ->put(route('clinical.results.update', $this->resultado), $this->datos(['patient_id' => $this->pacienteZ->id]))
            ->assertSessionHasErrors('patient_id');

        $this->assertIntacto();
    }

    public function test_la_medica_titular_edita_y_borra_su_resultado(): void
    {
        $this->actingAs($this->medicaA)
            ->put(route('clinical.results.update', $this->resultado), $this->datos())
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertSame('TITULO-CAMBIADO', $this->resultado->fresh()->title);

        $this->actingAs($this->medicaA)
            ->delete(route('clinical.results.destroy', $this->resultado))
            ->assertRedirect();
        $this->assertSoftDeleted('clinical_results', ['id' => $this->resultado->id]);
    }

    public function test_el_administrador_de_la_misma_organizacion_conserva_su_acceso(): void
    {
        $adminA = $this->usuario('admin-a', 'Administrador', $this->orgA);

        $this->actingAs($adminA)
            ->put(route('clinical.results.update', $this->resultado), $this->datos())
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertSame('TITULO-CAMBIADO', $this->resultado->fresh()->title);

        $this->actingAs($adminA)->delete(route('clinical.results.destroy', $this->resultado))->assertRedirect();
        $this->assertSoftDeleted('clinical_results', ['id' => $this->resultado->id]);
    }

    public function test_no_se_sube_un_resultado_a_un_paciente_de_otra_organizacion(): void
    {
        $archivo = fn () => UploadedFile::fake()->create('nuevo.pdf', 5, 'application/pdf');

        $this->actingAs($this->medicaA)
            ->post(route('clinical.results.store'), $this->datos(['patient_id' => $this->pacienteZ->id, 'file' => $archivo()]))
            ->assertSessionHasErrors('patient_id');
        $this->actingAs($this->adminZ)
            ->post(route('clinical.results.store'), $this->datos(['file' => $archivo()]))
            ->assertSessionHasErrors('patient_id');

        $this->assertSame(1, ClinicalResult::withoutGlobalScopes()->count());
    }

    public function test_al_pasar_un_resultado_a_otro_paciente_se_quita_la_liga_a_la_consulta_del_primero(): void
    {
        $this->resultado->update(['consultation_id' => $this->consulta->id]);
        $otro = Patient::factory()->create(['organization_id' => $this->orgA->id, 'created_by_user_id' => $this->medicaA->id]);

        $this->actingAs($this->medicaA)
            ->put(route('clinical.results.update', $this->resultado), $this->datos(['patient_id' => $otro->id]))
            ->assertSessionHasNoErrors();

        $fresco = $this->resultado->fresh();
        $this->assertSame((int) $otro->id, (int) $fresco->patient_id);
        $this->assertNull($fresco->consultation_id, 'La consulta es del paciente anterior.');
    }

    public function test_editar_un_resultado_sin_cambiar_de_paciente_conserva_su_consulta(): void
    {
        $this->resultado->update(['consultation_id' => $this->consulta->id]);

        $this->actingAs($this->medicaA)
            ->put(route('clinical.results.update', $this->resultado), $this->datos())
            ->assertSessionHasNoErrors();

        $this->assertSame((int) $this->consulta->id, (int) $this->resultado->fresh()->consultation_id);
    }

    public function test_no_se_liga_un_resultado_a_una_consulta_borrada(): void
    {
        $borrada = $this->nuevaConsulta($this->medicaA, $this->doctorA);
        $borrada->delete();
        $this->assertSoftDeleted('consultations', ['id' => $borrada->id]);

        $this->actingAs($this->medicaA)
            ->post(route('clinical.results.store'), $this->datos([
                'consultation_id' => $borrada->id, 'file' => UploadedFile::fake()->create('nuevo.pdf', 5, 'application/pdf'),
            ]))
            ->assertSessionHasErrors('consultation_id');

        $this->assertSame(1, ClinicalResult::withoutGlobalScopes()->count());
    }

    public function test_no_se_liga_un_resultado_a_la_consulta_de_otro_paciente(): void
    {
        $otro = Patient::factory()->create(['organization_id' => $this->orgA->id, 'created_by_user_id' => $this->medicaA->id]);
        $otro->doctors()->attach($this->medicaA->id, ['role' => 'owner', 'access_granted_at' => now()]);
        $consultaDeOtro = $this->nuevaConsulta($this->medicaA, $this->doctorA, [], $otro);
        $consultaZ = $this->nuevaConsulta($this->medicoZ, null, [], $this->pacienteZ);

        foreach ([$consultaDeOtro, $consultaZ] as $consulta) {
            $this->actingAs($this->medicaA)
                ->post(route('clinical.results.store'), $this->datos([
                    'consultation_id' => $consulta->id, 'file' => UploadedFile::fake()->create('nuevo.pdf', 5, 'application/pdf'),
                ]))
                ->assertSessionHasErrors('consultation_id');
        }

        $this->assertSame(1, ClinicalResult::withoutGlobalScopes()->count());
    }

    public function test_la_medica_sube_un_resultado_a_su_paciente_y_a_su_consulta(): void
    {
        $this->actingAs($this->medicaA)
            ->post(route('clinical.results.store'), $this->datos([
                'consultation_id' => $this->consulta->id, 'file' => UploadedFile::fake()->create('nuevo.pdf', 5, 'application/pdf'),
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $nuevo = ClinicalResult::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame((int) $this->paciente->id, (int) $nuevo->patient_id);
        $this->assertSame((int) $this->consulta->id, (int) $nuevo->consultation_id);
        $this->assertSame((int) $this->orgA->id, (int) $nuevo->organization_id);
    }

    public function test_la_enfermera_del_equipo_de_la_titular_conserva_su_acceso(): void
    {
        $enfermera = $this->usuario('enfermera-a', 'Enfermería', $this->orgA);
        $this->alEquipoDe($this->medicaA, $enfermera, $this->orgA);

        $this->actingAs($enfermera)
            ->put(route('clinical.results.update', $this->resultado), $this->datos())
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertSame('TITULO-CAMBIADO', $this->resultado->fresh()->title);
    }
}
