<?php

namespace Tests\Feature\Security;

use App\Domain\Clinical\Services\VirtualDoctorAiService;
use App\Http\Controllers\Clinical\VirtualDoctorController;
use App\Models\ClinicalMedia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * H14 (verificación de acceso a consultas, 2026-11-28), escrituras menores sobre la consulta de otro médico:
 * el Doctor Virtual guardaba su respuesta en virtual_doctor_notes de una consulta ajena y el Residente ligaba un adjunto
 * a cualquier consulta del paciente. Misma regla que H5: escribe sobre la consulta su autor o el médico titular.
 */
class AccesoConsultasEscriturasMenoresTest extends AccesoConsultasTestCase
{
    private function iaFicticia(): void
    {
        $this->mock(VirtualDoctorAiService::class, function ($m) {
            $m->shouldReceive('askForConsultation')->andReturn('Respuesta ficticia de la IA');
            $m->shouldReceive('getLastUsage')->andReturn(null);
            $m->shouldReceive('getLastUsedModel')->andReturn(null);
        });
    }

    private function colegaConVistaCompleta(): void
    {
        DB::table('doctor_patient')->where('patient_id', $this->paciente->id)->where('user_id', $this->medicoB->id)
            ->update(['permissions' => json_encode(['view_all_consultations' => true])]);
    }

    public function test_h14_el_doctor_virtual_no_escribe_en_la_consulta_de_otro_medico(): void
    {
        $this->iaFicticia();
        $this->colegaConVistaCompleta();

        $respuesta = $this->actingAs($this->medicoB)
            ->postJson(route('clinical.consultations.virtual-doctor', $this->consulta), ['question' => '¿Algo que vigilar?'])
            ->assertOk()
            ->assertJsonPath('saved', false)
            ->assertJsonPath('saved_notice', VirtualDoctorController::NOT_SAVED_NOTICE);

        // La pantalla solo pinta `answer`: el aviso tiene que venir dentro (segunda lectura, hallazgo 6).
        $this->assertStringContainsString('Respuesta ficticia de la IA', $respuesta->json('answer'));
        $this->assertStringContainsString(VirtualDoctorController::NOT_SAVED_NOTICE, $respuesta->json('answer'));
        $this->assertEmpty($this->fresca()->virtual_doctor_notes);
    }

    public function test_h14_el_doctor_virtual_si_guarda_en_la_consulta_de_la_autora(): void
    {
        $this->iaFicticia();

        $this->actingAs($this->medicaA)
            ->postJson(route('clinical.consultations.virtual-doctor', $this->consulta), ['question' => '¿Algo que vigilar?'])
            ->assertOk()
            ->assertJsonPath('saved', true)
            ->assertJsonPath('saved_notice', null)
            ->assertJsonPath('answer', 'Respuesta ficticia de la IA');

        $this->assertStringContainsString('Respuesta ficticia de la IA', (string) $this->fresca()->virtual_doctor_notes);
    }

    public function test_h14_el_residente_solo_ofrece_las_consultas_en_las_que_se_puede_ligar_el_adjunto(): void
    {
        Storage::fake('public');
        $consultaB = $this->nuevaConsulta($this->medicoB, null);

        $ofrecidas = $this->actingAs($this->medicoB)
            ->postJson(route('v2.residente.attachment.upload'), [
                'patient_id' => $this->paciente->id,
                'file' => \Illuminate\Http\UploadedFile::fake()->image('herida.jpg', 50, 50),
            ])
            ->assertOk()
            ->json('consultations.*.id');

        $this->assertSame([$consultaB->id], $ofrecidas);

        $deLaAutora = $this->actingAs($this->medicaA)
            ->postJson(route('v2.residente.attachment.upload'), [
                'patient_id' => $this->paciente->id,
                'file' => \Illuminate\Http\UploadedFile::fake()->image('herida.jpg', 50, 50),
            ])
            ->assertOk()
            ->json('consultations.*.id');

        $this->assertContains($this->consulta->id, $deLaAutora);
        $this->assertNotContains($consultaB->id, $deLaAutora);
    }

    private function adjuntoEnEspera(): string
    {
        Storage::fake('public');
        $token = (string) Str::uuid();
        Storage::disk('public')->put("residente-staging/{$token}.pdf", '%PDF-1.4 sintetico');
        cache()->put("residente.attach.{$token}", [
            'user_id' => $this->medicoB->id, 'patient_id' => $this->paciente->id, 'disk' => 'public',
            'path' => "residente-staging/{$token}.pdf", 'mime' => 'application/pdf', 'size' => 18,
            'original_name' => 'adjunto.pdf', 'kind' => 'media', 'media_type' => 'document',
        ], now()->addHours(2));

        return $token;
    }

    public function test_h14_el_residente_no_liga_un_adjunto_a_la_consulta_de_otro_medico(): void
    {
        $token = $this->adjuntoEnEspera();

        $this->actingAs($this->medicoB)
            ->postJson(route('v2.residente.attachment.confirm'), ['token' => $token, 'destination' => 'media', 'consultation_id' => $this->consulta->id])
            ->assertForbidden();

        $this->assertDatabaseMissing('clinical_media', ['consultation_id' => $this->consulta->id]);
    }

    public function test_h14_el_residente_si_liga_el_adjunto_a_la_consulta_propia_o_al_paciente(): void
    {
        $consultaB = $this->nuevaConsulta($this->medicoB, null);

        $this->actingAs($this->medicoB)
            ->postJson(route('v2.residente.attachment.confirm'), ['token' => $this->adjuntoEnEspera(), 'destination' => 'media', 'consultation_id' => $consultaB->id])
            ->assertOk();
        $this->actingAs($this->medicoB)
            ->postJson(route('v2.residente.attachment.confirm'), ['token' => $this->adjuntoEnEspera(), 'destination' => 'media'])
            ->assertOk();

        $this->assertSame(1, ClinicalMedia::where('consultation_id', $consultaB->id)->count());
        $this->assertSame(1, ClinicalMedia::whereNull('consultation_id')->where('patient_id', $this->paciente->id)->count());
    }
}
