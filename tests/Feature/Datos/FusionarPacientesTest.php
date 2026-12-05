<?php

namespace Tests\Feature\Datos;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** exclie:datos:fusionar-pacientes — datos ficticios. */
class FusionarPacientesTest extends TestCase
{
    use DatosFixtures;
    use RefreshDatabase;

    private function pin(int $userId, int $patientId): void
    {
        DB::table('user_pinned_patients')->insert(['user_id' => $userId, 'patient_id' => $patientId, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_ensayo_no_escribe_y_apply_mueve_respetando_unicos(): void
    {
        [$otroMedico] = $this->makeDoctor();
        $s = $this->patient(['legacy_id' => 7, 'first_name' => 'ANA', 'paternal_last_name' => 'PEREZ', 'birth_date' => '1990-01-01', 'blood_type' => 'Desco']);
        $d = $this->patient(['first_name' => 'Ana', 'paternal_last_name' => 'Pérez', 'birth_date' => '1990-01-01', 'blood_type' => 'O+',
            'curp' => 'PEXA900101MCHRNN01', 'mobile_phone' => '6140000000']);

        // Pivote: el mismo médico en ambos (guest en el sobreviviente, owner en el duplicado) + otro médico solo en el duplicado.
        $this->link($s, $this->doctorUser->id, 'guest');
        $this->link($d, $this->doctorUser->id, 'owner');
        $this->link($d, $otroMedico->id, 'owner');
        // Fijados: único (user_id, patient_id).
        $this->pin($this->doctorUser->id, $s);
        $this->pin($this->doctorUser->id, $d);
        $this->pin($otroMedico->id, $d);
        $c1 = $this->consultation($d);
        $c2 = $this->consultation($d);
        $cs = $this->consultation($s);

        // Ensayo
        $dir = $this->outDir();
        $this->artisan('exclie:datos:fusionar-pacientes', ['sobreviviente' => $s, 'duplicado' => $d, '--dir' => $dir])->assertSuccessful();
        $this->assertSame(2, DB::table('consultations')->where('patient_id', $d)->count());
        $this->assertNull(DB::table('patients')->where('id', $d)->value('deleted_at'));
        $r = json_decode(file_get_contents("$dir/reporte.json"), true);
        $this->assertSame('ENSAYO', $r['modo']);
        $this->assertSame(2, $r['tablas']['consultations.patient_id']['filas']);
        $this->assertSame(1, $r['tablas']['user_pinned_patients.patient_id']['movidas']);
        $this->assertSame(1, count($r['tablas']['user_pinned_patients.patient_id']['conflicto_sin_mover']));
        $this->assertTrue($r['misma_clave_nombre_fecha']);
        $this->assertContains('curp', $r['campos_a_completar']);
        $this->assertFileDoesNotExist("$dir/respaldo.jsonl");

        // Apply
        $dir = $this->outDir();
        $this->artisan('exclie:datos:fusionar-pacientes', ['sobreviviente' => $s, 'duplicado' => $d, '--apply' => true, '--motivo' => 'Duplicado de prueba', '--dir' => $dir])->assertSuccessful();

        $this->assertEqualsCanonicalizing([$c1, $c2, $cs], DB::table('consultations')->where('patient_id', $s)->pluck('id')->all());
        // doctor_patient: sin duplicar; el médico común queda owner (rol más fuerte); el otro médico pasa al sobreviviente.
        $this->assertSame(1, DB::table('doctor_patient')->where('patient_id', $s)->where('user_id', $this->doctorUser->id)->count());
        $this->assertSame('owner', DB::table('doctor_patient')->where('patient_id', $s)->where('user_id', $this->doctorUser->id)->value('role'));
        $this->assertTrue(DB::table('doctor_patient')->where('patient_id', $s)->where('user_id', $otroMedico->id)->exists());
        // Fijados: el que chocaba se queda en el duplicado.
        $this->assertSame(2, DB::table('user_pinned_patients')->where('patient_id', $s)->count());

        $sv = DB::table('patients')->where('id', $s)->first();
        $this->assertSame('PEXA900101MCHRNN01', $sv->curp);
        $this->assertSame('6140000000', $sv->mobile_phone);
        $this->assertSame('O+', $sv->blood_type);
        $this->assertSame('ANA', $sv->first_name);

        $dp = DB::table('patients')->where('id', $d)->first();
        $this->assertNotNull($dp->deleted_at);
        $this->assertSame('Duplicado de prueba', $dp->deleted_reason);
        $this->assertSame($s, (int) $dp->merged_into_patient_id);
        $this->assertNull($dp->curp);

        $this->assertTrue(DB::table('audit_logs')->where('action', 'patient.merged')->where('entity_id', $s)->exists());
        $this->assertTrue(DB::table('audit_logs')->where('action', 'patient.merged_away')->where('entity_id', $d)->exists());
        $this->assertFileExists("$dir/respaldo.jsonl");

        // Idempotente: segunda corrida no hace nada.
        $this->artisan('exclie:datos:fusionar-pacientes', ['sobreviviente' => $s, 'duplicado' => $d, '--apply' => true, '--dir' => $this->outDir()])
            ->expectsOutputToContain('ya estaba fusionado')->assertSuccessful();
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'patient.merged')->count());
    }

    public function test_rechaza_organizaciones_distintas(): void
    {
        $otra = \App\Models\Organization::forceCreate(['name' => 'Otra', 'slug' => 'otra-fus', 'status' => 'active']);
        $s = $this->patient();
        $d = $this->patient(['organization_id' => $otra->id]);
        $this->artisan('exclie:datos:fusionar-pacientes', ['sobreviviente' => $s, 'duplicado' => $d, '--apply' => true, '--dir' => $this->outDir()])->assertFailed();
        $this->assertNull(DB::table('patients')->where('id', $d)->value('deleted_at'));
    }
}
