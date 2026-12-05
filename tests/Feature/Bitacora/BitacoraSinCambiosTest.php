<?php

namespace Tests\Feature\Bitacora;

use App\Domain\Clinical\Services\CadenaDeHuellas;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Models\Patient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Datos\DatosFixtures;
use Tests\TestCase;

/**
 * Los comandos que reescribían renglones de bitácora ya no lo hacen: la fusión de pacientes no mueve las lecturas del
 * duplicado, la fusión de organizaciones se niega si borrar en duro alteraría la bitácora y la limpieza de la demo no
 * borra versiones de consulta a mano. Datos ficticios.
 */
class BitacoraSinCambiosTest extends TestCase
{
    use DatosFixtures;
    use RefreshDatabase;

    private function leer(int $patientId): void
    {
        $r = Request::create('/prueba', 'GET');
        $r->setUserResolver(fn () => $this->doctorUser);
        PatientAccessLogger::log(Patient::withoutGlobalScopes()->findOrFail($patientId), 'view_expediente', $r);
    }

    public function test_fusionar_pacientes_no_mueve_las_lecturas_del_duplicado(): void
    {
        $s = $this->patient(['first_name' => 'ANA', 'paternal_last_name' => 'PRUEBA', 'birth_date' => '1990-01-01']);
        $d = $this->patient(['first_name' => 'Ana', 'paternal_last_name' => 'Prueba', 'birth_date' => '1990-01-01']);
        $this->link($s, $this->doctorUser->id);
        $this->link($d, $this->doctorUser->id);
        $this->leer($d);

        $this->artisan('exclie:datos:fusionar-pacientes', ['sobreviviente' => $s, 'duplicado' => $d, '--apply' => true,
            '--motivo' => 'Duplicado de prueba', '--dir' => $this->outDir()])->assertSuccessful();

        $this->assertSame(1, DB::table('patient_record_views')->where('patient_id', $d)->count());
        $this->assertSame(0, DB::table('patient_record_views')->where('patient_id', $s)->count());
        $this->assertSame([], CadenaDeHuellas::verificar('patient_record_views')['roturas']);
        $this->assertSame([], CadenaDeHuellas::verificar('audit_logs')['roturas']);
        $this->assertNotNull(DB::table('audit_logs')->where('action', 'patient.merged')->value('chain_hash'));

        // M4: el paciente sigue viendo quién consultó su duplicado, sin mover renglones.
        $vistas = app(\App\Domain\Privacy\Services\RecordAccessTimeline::class)->forPatient(Patient::withoutGlobalScopes()->findOrFail($s))['views'];
        $this->assertCount(1, $vistas);
        $this->assertSame('Abrió tu expediente', $vistas[0]['action']);
    }

    public function test_un_fallo_al_aplicar_el_dictado_no_manda_el_contenido_al_log(): void
    {
        \Illuminate\Support\Facades\Log::spy();
        $d = $this->patient();
        $c = $this->consultation($d);
        // Un diagnóstico con un código demasiado largo hace fallar el INSERT; el mensaje de esa QueryException trae los
        // valores (aquí, la descripción clínica ficticia).
        app(\App\Domain\Clinical\Actions\SaveVoiceDictationSessionAction::class)($c, [
            'session_id' => (string) \Illuminate\Support\Str::uuid(), 'audio_gcs_uri' => 'gs://ficticio/a.wav', 'transcription' => 'Texto ficticio',
            'ai_metadata' => ['provider' => 'ficticio', 'model' => 'ficticio', 'tokens_used' => 1, 'latency_ms' => 1],
            'structured_documents' => ['diagnoses' => [['cie10_code' => str_repeat('X', 600), 'description' => 'Contenido clínico ficticio']]],
        ], $this->doctorUser->id);

        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->withArgs(fn ($m, $ctx) => $m === 'voice.apply_diagnosis_failed'
            && str_contains($ctx['error'], '1406') && ! str_contains(json_encode($ctx, JSON_UNESCAPED_UNICODE), 'Contenido clínico'))->once();
    }

    public function test_la_limpieza_de_la_demo_se_lleva_sus_renglones_sin_romper_la_cadena(): void
    {
        config(['scout.driver' => null, 'demo.enabled' => true]);
        $peticion = Request::create('/demo/start/medico', 'POST', [], [], [], ['REMOTE_ADDR' => '10.0.0.9']);
        $peticion->setLaravelSession(app('session.store'));
        $sesion = app(\App\Domain\Demo\Actions\ProvisionDemoSessionAction::class)->execute($peticion, 'medico');
        $orgDemo = (int) $sesion->organization_id;
        $consulta = \App\Models\Consultation::withoutGlobalScopes()->where('organization_id', $orgDemo)->firstOrFail();

        $antes = $this->patient();
        $this->leer($antes);
        $this->actingAs($sesion->user);
        DB::transaction(fn () => app(\App\Domain\Clinical\Actions\RecordConsultationVersionAction::class)->execute($consulta));
        $this->leer($antes);

        $version = DB::table('consultation_versions')->where('consultation_id', $consulta->id)->first();
        $this->assertSame($orgDemo, (int) $version->chain_org_id, 'La versión de la demo va en la cadena de la demo.');

        $sesion->update(['expires_at' => now()->subMinute()]);
        $this->artisan('exclie:demo:cleanup')->assertSuccessful();

        $this->assertNull(\App\Models\Organization::find($orgDemo));
        $this->assertSame(0, DB::table('consultation_versions')->where('consultation_id', $consulta->id)->count());
        foreach (array_keys(CadenaDeHuellas::COLUMNAS) as $tabla) {
            $this->assertSame([], CadenaDeHuellas::verificar($tabla)['roturas'], $tabla);
        }
    }
}
