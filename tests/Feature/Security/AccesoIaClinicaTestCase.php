<?php

namespace Tests\Feature\Security;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Escenario de las pruebas de acceso a la IA clínica (revisión del 2026-11-28 y su segunda vuelta). Sobre el de
 * AccesoConsultasTestCase (la médica A titular de una consulta con SOAP; el médico B invitado sin
 * view_all_consultations), en la organización A: una asistente y una enfermera del equipo de la médica A, un
 * Administrador sin rol clínico y la cuenta de paciente del propio paciente; en la organización Z, otro paciente.
 * Datos ficticios. Nada sale a la red: Http::preventStrayRequests y Vertex «configurado» con token de prueba.
 */
abstract class AccesoIaClinicaTestCase extends AccesoConsultasTestCase
{
    protected const ANALISIS = 'ANALISIS-FICTICIO-DE-A';

    protected User $asistenteA;

    protected User $enfermeraA;

    protected User $adminA;

    protected User $pacienteUser;

    protected Patient $pacienteZ;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'ai_phi.vertex.project' => 'test-project',
            'ai_phi.vertex.enabled' => true,
            'ai_phi.allow_direct_fallback' => false,
            'ai.providers.vertex-anthropic.project' => 'test-project',
            'services.anthropic.api_key' => null,
        ]);
        Cache::put('residente.vertex_token', 'fake-token', 3600);
        Cache::put('residente.vertex_anthropic_ok', true, 3600);

        DB::table('consultations')->where('id', $this->consulta->id)->update(['assessment' => self::ANALISIS]);

        $this->asistenteA = $this->usuario('asistente-a', 'Asistente', $this->orgA);
        $this->enfermeraA = $this->usuario('enfermera-a', 'Enfermería', $this->orgA);
        $this->adminA = $this->usuario('admin-a', 'Administrador', $this->orgA);
        $this->alEquipoDe($this->medicaA, $this->asistenteA, $this->orgA);
        $this->alEquipoDe($this->medicaA, $this->enfermeraA, $this->orgA);

        $this->pacienteUser = $this->usuario('paciente', 'Paciente', $this->orgA);
        DB::table('patients')->where('id', $this->paciente->id)->update(['user_id' => $this->pacienteUser->id]);

        $this->pacienteZ = Patient::factory()->create(['organization_id' => $this->orgZ->id, 'created_by_user_id' => $this->medicoZ->id]);
    }

    /** Consulta escrita por el médico B (la única que B ve en pantalla). */
    protected function consultaDeB(array $attrs = []): \App\Models\Consultation
    {
        return $this->nuevaConsulta($this->medicoB, null, $attrs + ['reason' => 'MOTIVO-PROPIO-DE-B']);
    }
}
