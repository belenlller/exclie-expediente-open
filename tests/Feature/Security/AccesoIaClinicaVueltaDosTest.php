<?php

namespace Tests\Feature\Security;

use App\Domain\Clinical\Services\ClinicalAiAccess;

/**
 * Segunda vuelta de la revisión de acceso a la IA (2026-11-29), puntos B4 (sin el rol, 403 exista o no el id de la
 * URL) y A1 (voz: token del microservicio y contexto del paciente). Los demás puntos tienen su archivo AccesoIa*Test.
 */
class AccesoIaClinicaVueltaDosTest extends AccesoIaClinicaTestCase
{
    private const SECRETO_VOZ = 'secreto-solo-de-prueba-para-jwt-de-voz-0123456789';

    // ── B4: sin el rol, 403 exista o no el id de la URL ──────────────────────────────────────────────────────────

    public function test_b4_sin_rol_clinico_la_respuesta_no_depende_de_que_exista_el_paciente(): void
    {
        $ids = [$this->paciente->id, $this->pacienteZ->id, 999999];

        foreach ($ids as $id) {
            $this->actingAs($this->asistenteA)
                ->postJson("/clinical/patients/{$id}/virtual-doctor", ['question' => '¿diferenciales?'])
                ->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_CLINICAL);
            $this->actingAs($this->asistenteA)
                ->postJson("/clinical/patients/{$id}/radiology-reports/generate", [])
                ->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_CLINICAL);
        }

        foreach ([$this->consulta->id, 999999] as $id) {
            $this->actingAs($this->asistenteA)
                ->postJson("/clinical/consultations/{$id}/virtual-doctor", ['question' => '¿diferenciales?'])
                ->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_CLINICAL);
        }

        $this->actingAs($this->asistenteA)->postJson('/clinical/results/999999/ai-summary')
            ->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_CLINICAL);
        $this->actingAs($this->asistenteA)->postJson('/v2/dermatome-assessments/999999/ai-summary')
            ->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_CLINICAL);
    }

    public function test_b4_con_rol_clinico_el_id_ajeno_y_el_inexistente_dan_lo_mismo(): void
    {
        foreach ([$this->pacienteZ->id, 999999] as $id) {
            $this->actingAs($this->medicaA)
                ->postJson("/clinical/patients/{$id}/virtual-doctor", ['question' => '¿diferenciales?'])
                ->assertNotFound();
        }
    }

    // ── A1: voz (token del microservicio y contexto del paciente) ────────────────────────────────────────────────

    public function test_a1_el_token_de_voz_es_solo_del_personal_clinico(): void
    {
        config(['services.exclie_voice.jwt_secret' => self::SECRETO_VOZ]);

        foreach ([$this->asistenteA, $this->adminA] as $u) {
            $this->actingAs($u)->getJson('/api/voice/internal-token')
                ->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_CLINICAL);
        }
        foreach ([$this->medicaA, $this->enfermeraA] as $u) {
            $this->actingAs($u)->getJson('/api/voice/internal-token')->assertOk()->assertJsonStructure(['token']);
        }
    }

    public function test_a1_el_contexto_de_voz_exige_rol_clinico_y_paciente_de_su_establecimiento(): void
    {
        config(['services.exclie_voice.jwt_secret' => self::SECRETO_VOZ]);
        $adminMedicoZ = $this->usuario('admin-medico-z', 'Administrador', $this->orgZ);
        $adminMedicoZ->assignRole('Médico');
        $ruta = "/api/internal/voice/patients/{$this->paciente->id}/context";

        // Asistente del equipo (ve al paciente), Administrador de otro establecimiento y Administrador-médico de otro
        // establecimiento: 404, sin contexto.
        foreach ([$this->asistenteA, $this->adminZ, $adminMedicoZ] as $u) {
            $this->getJson($ruta, $this->jwtVoz($u->id))->assertNotFound()->assertDontSee(self::SOAP);
        }

        $this->getJson($ruta, $this->jwtVoz($this->medicaA->id))->assertOk()->assertJsonCount(1, 'previous_consultations');
    }

    /** JWT del microservicio de voz a nombre de un usuario, como en VozInternaPorUsuarioTest. */
    private function jwtVoz(int $sub): array
    {
        $jwt = \Firebase\JWT\JWT::encode(
            ['iss' => 'exclie-voice-microservice', 'sub' => (string) $sub, 'iat' => time(), 'exp' => time() + 600],
            self::SECRETO_VOZ, 'HS256',
        );

        return ['Authorization' => 'Bearer '.$jwt, 'Accept' => 'application/json'];
    }
}
