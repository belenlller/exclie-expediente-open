<?php

namespace Tests\Feature\Datos;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** exclie:datos:reasignar-huerfanos — datos ficticios. */
class ReasignarHuerfanosTest extends TestCase
{
    use DatosFixtures;
    use RefreshDatabase;

    private function owners(int $patientId): array
    {
        return DB::table('doctor_patient')->where('patient_id', $patientId)->orderBy('user_id')->pluck('user_id')->map(fn ($v) => (int) $v)->all();
    }

    public function test_reglas_ensayo_apply_e_idempotencia(): void
    {
        [$otroMedico, $otroDoctor] = $this->makeDoctor();
        $asistente = $this->makeUser('Asistente');
        $asistenteAmbiguo = $this->makeUser('Asistente');
        DB::table('doctor_team_members')->insert([
            ['organization_id' => $this->org->id, 'principal_user_id' => $otroMedico->id, 'member_user_id' => $asistente->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $this->org->id, 'principal_user_id' => $otroMedico->id, 'member_user_id' => $asistenteAmbiguo->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $this->org->id, 'principal_user_id' => $this->doctorUser->id, 'member_user_id' => $asistenteAmbiguo->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ]);

        // (a) creado por asistente pero con consulta del otro médico → el médico de la consulta.
        $a = $this->patient(['created_by_user_id' => $asistente->id]);
        $this->consultation($a, ['doctor_id' => $otroDoctor->id, 'created_by_user_id' => $asistente->id]);
        // (b) sin consultas, creado por médico.
        $b = $this->patient(['created_by_user_id' => $this->doctorUser->id]);
        // (c) sin consultas, creado por asistente con un solo principal.
        $c = $this->patient(['created_by_user_id' => $asistente->id]);
        // ambiguo: asistente con dos principales.
        $amb = $this->patient(['created_by_user_id' => $asistenteAmbiguo->id]);
        // ya tiene pivote: no se toca.
        $ok = $this->patient();
        $this->link($ok, $this->doctorUser->id);
        // borrado: se ignora por defecto.
        $borrado = $this->patient(['deleted_at' => now()]);

        $dir = $this->outDir();
        $this->artisan('exclie:datos:reasignar-huerfanos', ['--dir' => $dir])->assertSuccessful();
        $this->assertSame([], $this->owners($a));
        $r = json_decode(file_get_contents("$dir/reporte.json"), true);
        $this->assertSame(4, $r['huerfanos']);
        $this->assertSame(['a_consultas' => 1, 'b_creador_medico' => 1, 'c_equipo' => 0], $r['resueltos']);
        $this->assertSame(2, $r['sin_resolver']['total']);

        $dir = $this->outDir();
        $this->artisan('exclie:datos:reasignar-huerfanos', ['--apply' => true, '--incluir-equipo' => true, '--dir' => $dir])->assertSuccessful();

        $this->assertSame([$otroMedico->id], $this->owners($a));
        $this->assertSame([$this->doctorUser->id], $this->owners($b));
        $this->assertSame([$otroMedico->id], $this->owners($c));
        $this->assertSame([], $this->owners($amb));
        $this->assertSame([$this->doctorUser->id], $this->owners($ok));
        $this->assertSame([], $this->owners($borrado));

        $row = DB::table('doctor_patient')->where('patient_id', $a)->first();
        $this->assertSame('owner', $row->role);
        $this->assertSame('reasignar_huerfanos', $row->legacy_origin);
        $this->assertNotNull($row->access_granted_at);
        $this->assertSame(3, DB::table('audit_logs')->where('action', 'patient.owner_reassigned')->count());
        $r = json_decode(file_get_contents("$dir/reporte.json"), true);
        $this->assertSame(['total' => 1, 'sin_creador' => 0, 'creador_no_medico' => 0, 'equipo_ambiguo' => 1, 'ids' => [$amb]], $r['sin_resolver']);
        $this->assertFileExists("$dir/respaldo.jsonl");

        // Idempotente: solo queda el ambiguo.
        $dir = $this->outDir();
        $this->artisan('exclie:datos:reasignar-huerfanos', ['--apply' => true, '--incluir-equipo' => true, '--dir' => $dir])->assertSuccessful();
        $r = json_decode(file_get_contents("$dir/reporte.json"), true);
        $this->assertSame(1, $r['huerfanos']);
        $this->assertSame(0, $r['filas_doctor_patient']);
        $this->assertSame(3, DB::table('audit_logs')->where('action', 'patient.owner_reassigned')->count());
    }

    public function test_medico_de_otra_organizacion_no_cuenta(): void
    {
        $otraOrg = \App\Models\Organization::forceCreate(['name' => 'Otra', 'slug' => 'otra-org', 'status' => 'active']);
        [$ajeno] = $this->makeDoctor($otraOrg->id);
        $p = $this->patient(['created_by_user_id' => $ajeno->id]);

        $this->artisan('exclie:datos:reasignar-huerfanos', ['--apply' => true, '--dir' => $this->outDir()])->assertSuccessful();
        $this->assertSame([], $this->owners($p));
    }
}
