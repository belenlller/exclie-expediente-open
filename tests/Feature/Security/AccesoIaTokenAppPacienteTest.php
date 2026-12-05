<?php

namespace Tests\Feature\Security;

use App\Domain\Clinical\Services\ClinicalAiAccess;

/**
 * M1b de la segunda vuelta (2026-11-29): la app del paciente emite tokens con todas las habilidades ('*') a cualquier
 * cuenta con el rol Paciente, también a una que además es Médico; con ese token pasaba el rol clínico en /mcp/emr y en
 * /api/v1. Ahora lo clínico no acepta un token personal salvo que traiga la habilidad ClinicalAiAccess::TOKEN_ABILITY
 * escrita tal cual; el comodín no cuenta. La app sigue funcionando para el paciente.
 */
class AccesoIaTokenAppPacienteTest extends AccesoIaClinicaTestCase
{
    public function test_m1b_el_token_de_la_app_de_una_cuenta_medico_y_paciente_no_entra_a_lo_clinico(): void
    {
        $this->pacienteUser->assignRole('Médico');

        $token = $this->postJson('/api/patient/login', [
            'email' => $this->pacienteUser->email, 'password' => 'password', 'device_name' => 'telefono-de-prueba',
        ])->assertOk()->json('token');
        $this->assertNotEmpty($token);

        $this->withToken($token)->postJson('/mcp/emr', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => []])
            ->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_TOKEN);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/patients/'.$this->paciente->id)
            ->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_TOKEN);

        // Como paciente, la app sigue igual.
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/patient/me')->assertOk()->assertJsonPath('user.id', $this->pacienteUser->id);
    }

    public function test_m1b_un_token_con_comodin_no_cuenta_y_uno_con_la_habilidad_explicita_si(): void
    {
        $comodin = $this->medicaA->createToken('token-comodin', ['*'])->plainTextToken;
        $clinico = $this->medicaA->createToken('token-clinico', [ClinicalAiAccess::TOKEN_ABILITY])->plainTextToken;
        $listar = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => []];

        $this->withToken($comodin)->postJson('/mcp/emr', $listar)
            ->assertForbidden()->assertJsonPath('message', ClinicalAiAccess::MSG_TOKEN);

        $this->app['auth']->forgetGuards();
        $this->withToken($clinico)->postJson('/mcp/emr', $listar)->assertOk();
    }

    public function test_m1b_la_sesion_web_del_medico_no_cambia(): void
    {
        $this->actingAs($this->medicaA)->postJson('/v2/residente/consultation/confirm', [
            'patient_id' => $this->paciente->id, 'reason' => 'Consulta ficticia',
        ])->assertOk();
    }
}
