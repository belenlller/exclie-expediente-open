<?php

namespace Tests\Feature\Security;

use App\Mcp\Servers\EmrServer;
use App\Mcp\Tools\Emr\AddDiagnosisTool;
use App\Mcp\Tools\Emr\CreatePrescriptionTool;
use App\Models\ClinicalMedia;
use App\Models\ConsultationDiagnosis;
use App\Models\ConsultationImage;
use App\Models\ConsultationInsuranceReport;
use App\Models\ConsultationPrescription;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * H5 (verificación de acceso a consultas, 2026-11-28): diagnósticos, fotos, multimedia e informes de aseguradora de una
 * consulta se escribían o borraban sin ser autor ni titular. Reglas: diagnósticos, autor o titular (manageDiagnoses);
 * subir fotos y archivos, autor, titular o quien tenga «subir fotos clinicas» y sea de su equipo activo o Administrador
 * del establecimiento (uploadMedia, corrección de la segunda lectura); borrar fotos, autor o titular (deleteMedia). El
 * borrado físico de la foto no se cambia aquí (lo decide el dueño); solo se exige la autorización.
 */
class AccesoConsultasHijosEscrituraTest extends AccesoConsultasTestCase
{
    private function diagnostico(): ConsultationDiagnosis
    {
        return ConsultationDiagnosis::create([
            'consultation_id' => $this->consulta->id, 'code_system' => 'icd10', 'code' => 'J00',
            'description' => 'Rinofaringitis', 'is_primary' => true,
        ]);
    }

    private function foto(): ConsultationImage
    {
        $ruta = "clinical_photos/{$this->paciente->id}/foto-ficticia.jpg";
        Storage::disk('public')->put($ruta, 'jpeg-ficticio');

        return ConsultationImage::create(['consultation_id' => $this->consulta->id, 'path' => $ruta]);
    }

    private function informe(int $autorId): ConsultationInsuranceReport
    {
        $rel = 'informes-test/acceso-'.uniqid().'.pdf';
        @mkdir(dirname(storage_path('app/'.$rel)), 0775, true);
        file_put_contents(storage_path('app/'.$rel), '%PDF-1.4 sintetico');

        return ConsultationInsuranceReport::create([
            'consultation_id' => $this->consulta->id, 'user_id' => $autorId,
            'aseguradora_key' => 'demo', 'aseguradora_name' => 'Demo', 'pdf_path' => $rel, 'pdf_filename' => 'informe.pdf',
        ]);
    }

    public function test_h5_b_no_agrega_cambia_ni_borra_diagnosticos_de_la_consulta_de_a(): void
    {
        $dx = $this->diagnostico();

        $this->actingAs($this->medicoB)
            ->postJson(route('consultations.diagnoses.store', $this->consulta), ['code_system' => 'icd10', 'code' => 'Z00', 'description' => 'Agregado por B'])
            ->assertForbidden();
        $this->actingAs($this->medicoB)
            ->putJson(route('consultations.diagnoses.update', [$this->consulta, $dx]), ['code_system' => 'icd10', 'code' => 'Z00', 'description' => 'Cambiado por B'])
            ->assertForbidden();
        $this->actingAs($this->medicoB)
            ->deleteJson(route('consultations.diagnoses.destroy', [$this->consulta, $dx]))
            ->assertForbidden();

        $this->assertSame('J00', ConsultationDiagnosis::findOrFail($dx->id)->code);
        $this->assertSame(1, ConsultationDiagnosis::where('consultation_id', $this->consulta->id)->count());
    }

    public function test_h5_la_autora_si_maneja_los_diagnosticos(): void
    {
        $dx = $this->diagnostico();

        $this->actingAs($this->medicaA)
            ->postJson(route('consultations.diagnoses.store', $this->consulta), ['code_system' => 'icd10', 'code' => 'Z00', 'description' => 'Control'])
            ->assertCreated();
        $this->actingAs($this->medicaA)
            ->putJson(route('consultations.diagnoses.update', [$this->consulta, $dx]), ['code_system' => 'icd10', 'code' => 'J01', 'description' => 'Sinusitis'])
            ->assertOk();
        $this->actingAs($this->medicaA)
            ->deleteJson(route('consultations.diagnoses.destroy', [$this->consulta, $dx]))
            ->assertNoContent();
    }

    public function test_h5_b_no_sube_ni_borra_fotos_ni_multimedia_de_la_consulta_de_a(): void
    {
        Storage::fake('public');
        $foto = $this->foto();

        $this->actingAs($this->medicoB)
            ->postJson(route('clinical.consultations.photos.store', $this->consulta), ['image' => UploadedFile::fake()->image('x.jpg')])
            ->assertForbidden();
        $this->actingAs($this->medicoB)
            ->deleteJson(route('clinical.consultations.photos.destroy', [$this->consulta, $foto]))
            ->assertForbidden();
        $this->actingAs($this->medicoB)
            ->postJson(route('consultations.media.store', $this->consulta), ['file' => UploadedFile::fake()->create('nota.pdf', 10, 'application/pdf')])
            ->assertForbidden();

        $this->assertNotNull(ConsultationImage::find($foto->id));
        Storage::disk('public')->assertExists($foto->path);
        $this->assertDatabaseCount('consultation_images', 1);
        $this->assertDatabaseCount('clinical_media', 0);
    }

    public function test_h5_recepcion_del_equipo_no_borra_fotos(): void
    {
        Storage::fake('public');
        $foto = $this->foto();
        $recepcion = $this->usuario('recepcion-a', 'Asistente', $this->orgA);
        $this->alEquipoDe($this->medicaA, $recepcion, $this->orgA);

        $this->actingAs($recepcion)
            ->deleteJson(route('clinical.consultations.photos.destroy', [$this->consulta, $foto]))
            ->assertForbidden();

        Storage::disk('public')->assertExists($foto->path);
    }

    public function test_h5_la_autora_si_sube_y_borra_fotos_y_multimedia(): void
    {
        Storage::fake('public');
        $foto = $this->foto();

        $this->actingAs($this->medicaA)
            ->postJson(route('clinical.consultations.photos.store', $this->consulta), ['image' => UploadedFile::fake()->image('x.jpg')])
            ->assertOk()->assertJsonPath('success', true);
        $this->actingAs($this->medicaA)
            ->postJson(route('consultations.media.store', $this->consulta), ['file' => UploadedFile::fake()->create('nota.pdf', 10, 'application/pdf')])
            ->assertCreated();
        $this->actingAs($this->medicaA)
            ->deleteJson(route('clinical.consultations.photos.destroy', [$this->consulta, $foto]))
            ->assertOk()->assertJsonPath('success', true);

        $this->assertSame(1, ClinicalMedia::where('consultation_id', $this->consulta->id)->count());
    }

    public function test_h5_b_no_borra_el_informe_de_aseguradora_que_genero_a(): void
    {
        $informe = $this->informe($this->medicaA->id);

        $this->actingAs($this->medicoB)
            ->deleteJson(route('clinical.consultations.informes.destroy', $informe))
            ->assertForbidden();

        $this->assertNotNull(ConsultationInsuranceReport::find($informe->id));
        $this->assertFileExists(storage_path('app/'.$informe->pdf_path));
        @unlink(storage_path('app/'.$informe->pdf_path));
    }

    public function test_h5_quien_genero_el_informe_y_la_autora_si_lo_borran(): void
    {
        $deB = $this->informe($this->medicoB->id);
        $deOtro = $this->informe($this->medicoZ->id);

        $this->actingAs($this->medicoB)->deleteJson(route('clinical.consultations.informes.destroy', $deB))->assertOk();
        $this->actingAs($this->medicaA)->deleteJson(route('clinical.consultations.informes.destroy', $deOtro))->assertOk();

        $this->assertSame(0, ConsultationInsuranceReport::where('consultation_id', $this->consulta->id)->count());
    }

    public function test_h5_mcp_b_no_agrega_diagnosticos_ni_recetas_a_la_consulta_de_a(): void
    {
        EmrServer::actingAs($this->medicoB)
            ->tool(AddDiagnosisTool::class, ['consultation_id' => $this->consulta->id, 'code' => 'Z00', 'description' => 'Agregado por MCP'])
            ->assertHasErrors(['Solo el autor de la consulta o el médico titular']);
        EmrServer::actingAs($this->medicoB)
            ->tool(CreatePrescriptionTool::class, [
                'consultation_id' => $this->consulta->id, 'medication' => 'Medicamento ficticio', 'dosage' => '1 tableta',
                'frequency' => 'cada 8 horas', 'duration' => '5 días',
            ])
            ->assertHasErrors(['Solo el autor de la consulta o el médico titular']);

        $this->assertSame(0, ConsultationDiagnosis::where('consultation_id', $this->consulta->id)->count());
        $this->assertSame(0, ConsultationPrescription::where('consultation_id', $this->consulta->id)->count());
    }

    public function test_h5_mcp_la_autora_si_agrega_diagnosticos_y_recetas(): void
    {
        EmrServer::actingAs($this->medicaA)
            ->tool(AddDiagnosisTool::class, ['consultation_id' => $this->consulta->id, 'code' => 'Z00', 'description' => 'Control'])
            ->assertHasNoErrors();
        EmrServer::actingAs($this->medicaA)
            ->tool(CreatePrescriptionTool::class, [
                'consultation_id' => $this->consulta->id, 'medication' => 'Medicamento ficticio', 'dosage' => '1 tableta',
                'frequency' => 'cada 8 horas', 'duration' => '5 días',
            ])
            ->assertHasNoErrors();

        $this->assertSame(1, ConsultationDiagnosis::where('consultation_id', $this->consulta->id)->count());
        $this->assertSame(1, ConsultationPrescription::where('consultation_id', $this->consulta->id)->count());
    }

    // ── Corrección de la segunda lectura (2026-11-28, hallazgo 1): subir con «subir fotos clinicas» y equipo ──

    private function subirFoto($usuario)
    {
        return $this->actingAs($usuario)
            ->postJson(route('clinical.consultations.photos.store', $this->consulta), ['image' => UploadedFile::fake()->image('x.jpg')]);
    }

    private function subirArchivo($usuario)
    {
        return $this->actingAs($usuario)
            ->postJson(route('consultations.media.store', $this->consulta), ['file' => UploadedFile::fake()->create('nota.pdf', 10, 'application/pdf')]);
    }

    public function test_h5_la_enfermeria_del_equipo_con_el_permiso_sigue_subiendo_fotos_y_archivos(): void
    {
        Storage::fake('public');
        $enfermera = $this->usuario('enfermera-a', 'Enfermería', $this->orgA);
        $this->alEquipoDe($this->medicaA, $enfermera, $this->orgA);

        $this->subirFoto($enfermera)->assertOk()->assertJsonPath('success', true);
        $this->subirArchivo($enfermera)->assertCreated();
    }

    public function test_h5_el_equipo_del_titular_que_no_es_autor_tambien_sube(): void
    {
        Storage::fake('public');
        $enfermera = $this->usuario('enfermera-a', 'Enfermería', $this->orgA);
        $this->alEquipoDe($this->medicaA, $enfermera, $this->orgA);
        $this->consulta = $this->nuevaConsulta($this->medicoB, $this->doctorA); // autor B, titular A

        $this->subirFoto($enfermera)->assertOk();
    }

    public function test_h5_el_administrador_del_establecimiento_sigue_subiendo_fotos(): void
    {
        Storage::fake('public');
        $adminA = $this->usuario('admin-a', 'Administrador', $this->orgA);

        $this->subirFoto($adminA)->assertOk()->assertJsonPath('success', true);
        $this->subirArchivo($adminA)->assertCreated();
    }

    public function test_h5_el_colega_con_el_permiso_pero_fuera_del_equipo_no_sube_y_el_mensaje_es_claro(): void
    {
        Storage::fake('public');
        $colega = $this->usuario('colega-a', 'Médico', $this->orgA);
        $this->paciente->doctors()->attach($colega->id, [
            'role' => 'guest', 'permissions' => json_encode(['view_all_consultations' => true]), 'access_granted_at' => now(),
        ]);

        $this->subirFoto($colega)->assertForbidden()
            ->assertJsonPath('message', \App\Policies\ConsultationPolicy::MSG_SUBIR_ARCHIVOS);
        $this->subirArchivo($colega)->assertForbidden();

        $this->assertDatabaseCount('consultation_images', 0);
        $this->assertDatabaseCount('clinical_media', 0);
    }

    public function test_h5_borrar_fotos_sigue_siendo_del_autor_o_titular_aunque_el_equipo_suba(): void
    {
        Storage::fake('public');
        $foto = $this->foto();
        $enfermera = $this->usuario('enfermera-a', 'Enfermería', $this->orgA);
        $this->alEquipoDe($this->medicaA, $enfermera, $this->orgA);

        $this->actingAs($enfermera)
            ->deleteJson(route('clinical.consultations.photos.destroy', [$this->consulta, $foto]))
            ->assertForbidden()
            ->assertJsonPath('message', \App\Policies\ConsultationPolicy::MSG_BORRAR_FOTOS);

        Storage::disk('public')->assertExists($foto->path);
    }

    public function test_h5_la_recepcion_que_escribio_la_consulta_sube_y_borra_fotos_en_ella(): void
    {
        Storage::fake('public');
        $recepcion = $this->usuario('recepcion-a', 'Asistente', $this->orgA);
        $this->alEquipoDe($this->medicaA, $recepcion, $this->orgA);
        $this->consulta = $this->nuevaConsulta($recepcion, $this->doctorA);

        $subida = $this->subirFoto($recepcion)->assertOk();
        $this->actingAs($recepcion)
            ->deleteJson(route('clinical.consultations.photos.destroy', [$this->consulta, $subida->json('image.id')]))
            ->assertOk();
    }

    public function test_h5_los_diagnosticos_siguen_siendo_del_autor_o_titular_con_mensaje_en_espanol(): void
    {
        $enfermera = $this->usuario('enfermera-a', 'Enfermería', $this->orgA);
        $this->alEquipoDe($this->medicaA, $enfermera, $this->orgA);

        $this->actingAs($enfermera)
            ->postJson(route('consultations.diagnoses.store', $this->consulta), ['code_system' => 'icd10', 'code' => 'Z00', 'description' => 'Control'])
            ->assertForbidden()
            ->assertJsonPath('message', \App\Policies\ConsultationPolicy::MSG_DIAGNOSTICOS);
    }

    public function test_h5_borrar_un_informe_ajeno_responde_en_espanol(): void
    {
        $informe = $this->informe($this->medicaA->id);

        $this->actingAs($this->medicoB)
            ->deleteJson(route('clinical.consultations.informes.destroy', $informe))
            ->assertForbidden()
            ->assertJsonPath('message', 'Solo quien generó el informe, quien escribió la consulta o su médico titular puede borrarlo.');

        @unlink(storage_path('app/'.$informe->pdf_path));
    }
}
