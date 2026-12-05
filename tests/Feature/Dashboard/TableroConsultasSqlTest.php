<?php

namespace Tests\Feature\Dashboard;

use App\Models\Appointment;
use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use App\Models\UserPinnedPatient;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Número de consultas SQL del tablero de inicio (punto 10 del encargo del tablero, 28-nov-2026).
 *
 * Mide la petición completa a /v2/dashboard y, aparte, las consultas que salen del tablero mismo (las que tienen en
 * su pila al controlador o a los servicios del tablero). Lo que importa: que no crezca con el número de citas del día
 * (antes había una consulta extra por cita) y que se quede bajo un tope. Datos ficticios.
 */
class TableroConsultasSqlTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Tope de consultas del tablero en una carga sin caché. Medido el 28-nov-2026 con esta misma prueba: antes del
     * cambio (a87eccb2) 51 con dos citas y 63 con seis (60 y 72 en la petición completa); después, 23 con dos y con
     * seis (32 en la petición). Antes había 26 lecturas de doctor_team_members y 13 de la zona horaria; ahora 9 y 1.
     * Esas 9 las repite la visibilidad de pacientes (scope global y visibleTo) en citas, resultados y seguimientos:
     * no son de este tablero. Dos de margen.
     */
    private const TOPE_TABLERO = 25;

    private Organization $org;

    private User $medico;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-11-28 18:00:00', 'UTC')); // 11:00 en Chihuahua

        foreach (['Médico', 'Administrador', 'Super Admin', 'Paciente'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->org = Organization::create([
            'name' => 'Consultorio ficticio', 'slug' => 'sql-'.uniqid(), 'status' => 'active',
            'timezone' => 'America/Chihuahua',
        ]);
        $this->medico = $this->usuario('Médico');
        Doctor::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->medico->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_las_consultas_del_tablero_no_crecen_con_las_citas_del_dia_y_quedan_bajo_el_tope(): void
    {
        $conDos = $this->medir(2);
        $conSeis = $this->medir(6);

        $detalle = "dos citas: {$conDos['tablero']} del tablero / {$conDos['total']} en la petición; "
            ."seis citas: {$conSeis['tablero']} del tablero / {$conSeis['total']} en la petición";
        fwrite(STDERR, "\n[tablero SQL] {$detalle}\n");

        $this->assertSame($conDos['tablero'], $conSeis['tablero'], "El tablero no debe hacer una consulta por cita ({$detalle})");
        $this->assertLessThanOrEqual(self::TOPE_TABLERO, $conSeis['tablero'], $detalle);
    }

    /** @return array{total: int, tablero: int} */
    private function medir(int $citas): array
    {
        $doctorId = Doctor::query()->where('user_id', $this->medico->id)->value('id');
        Appointment::query()->withoutGlobalScopes()->forceDelete();

        $pacientes = collect(range(1, 6))->map(function (int $i) {
            $p = Patient::factory()->create([
                'organization_id' => $this->org->id, 'created_by_user_id' => $this->medico->id,
                'first_name' => 'Ficticio'.$i, 'paternal_last_name' => 'Prueba',
            ]);
            $p->doctors()->attach($this->medico->id, ['role' => 'owner', 'access_granted_at' => now()]);

            return $p;
        });

        foreach ($pacientes as $i => $p) {
            foreach (['2026-08-10 10:00:00', '2026-10-05 12:00:00', '2026-11-20 09:30:00'] as $cuando) {
                Consultation::factory()->create([
                    'organization_id' => $this->org->id, 'patient_id' => $p->id, 'doctor_id' => $doctorId,
                    'created_by_user_id' => $this->medico->id, 'consulted_at' => $cuando,
                ]);
            }
            ClinicalResult::factory()->create([
                'organization_id' => $this->org->id, 'patient_id' => $p->id, 'created_by_user_id' => $this->medico->id,
            ]);
        }

        UserPinnedPatient::create([
            'user_id' => $this->medico->id, 'patient_id' => $pacientes->first()->id, 'status' => 'Nuevo', 'reason' => 'Control',
        ]);

        // Citas de hoy en la tarde (hora de Chihuahua), guardadas en UTC como las guarda la agenda.
        for ($i = 0; $i < $citas; $i++) {
            $inicio = Carbon::parse('2026-11-28 15:00:00', 'America/Chihuahua')->addMinutes(30 * $i)->utc();
            Appointment::factory()->create([
                'user_id' => $this->medico->id, 'doctor_id' => $doctorId, 'patient_id' => $pacientes[$i % 6]->id,
                'start' => $inicio, 'end' => $inicio->copy()->addMinutes(30), 'status' => Appointment::STATUS_CONFIRMED,
            ]);
        }

        // Cada medida con caché vacía y un usuario recién leído: si no, la segunda reutiliza los roles que la primera
        // dejó cargados en el mismo objeto y sale con menos consultas sin que el tablero haya cambiado.
        cache()->flush();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $usuario = User::query()->findOrFail($this->medico->id);

        $total = 0;
        $tablero = 0;
        $sentencias = [];
        $escuchar = true;
        DB::listen(function ($q) use (&$total, &$tablero, &$sentencias, &$escuchar) {
            if (! $escuchar) {
                return;
            }
            $total++;
            $sentencias[] = $q->sql;
            // Solo clases de la app (el espacio de nombres de esta prueba también dice «Dashboard»).
            foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 80) as $marco) {
                $clase = $marco['class'] ?? '';
                if (str_starts_with($clase, 'App\\') && str_contains($clase, 'Dashboard')) {
                    $tablero++;
                    break;
                }
            }
        });

        $this->actingAs($usuario)->get('/v2/dashboard')->assertOk();
        $escuchar = false;

        // Para revisar a mano qué consultas son: TABLERO_SQL_VOLCADO=/ruta/archivo.txt (solo la forma, sin valores).
        if ($volcado = getenv('TABLERO_SQL_VOLCADO')) {
            file_put_contents($volcado, "--- {$citas} citas: {$total} consultas\n".implode("\n", $sentencias)."\n", FILE_APPEND);
        }

        return ['total' => $total, 'tablero' => $tablero];
    }

    private function usuario(string $rol): User
    {
        $u = User::factory()->create([
            'is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id,
        ]);
        $u->assignRole($rol);
        $u->organizations()->attach($this->org->id);

        return $u;
    }
}
