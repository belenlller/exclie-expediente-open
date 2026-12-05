<?php

namespace Tests\Feature\Clinical;

use App\Domain\Identity\Services\PatientSearchService;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Scout\Builder as ScoutBuilder;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\NullEngine;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Revisión independiente de la lista de pacientes (Auditoría, 28-nov-2026; escrita por un revisor distinto del autor).
 * Intenta saltarse la visibilidad por cada camino de la búsqueda (Meilisearch, tokens, recientes, id exacto, fecha,
 * teléfono, filtros y pacientes del día), más URLs fabricadas, tope de resultados y consultas por renglón.
 * Datos ficticios.
 */
class PatientIndexVisibilidadAdversarialTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $doctorA;

    private User $doctorB;

    private User $doctorC;

    public static array $meiliWheres = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Super Admin', 'Administrador', 'Médico', 'Asistente', 'Paciente'] as $name) {
            Role::findOrCreate($name);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->orgA = Organization::create(['name' => 'Org A rev', 'slug' => 'org-a-rev', 'status' => 'active']);
        $this->orgB = Organization::create(['name' => 'Org B rev', 'slug' => 'org-b-rev', 'status' => 'active']);

        $this->doctorA = $this->makeUser('a-rev@test.com', $this->orgA, 'Médico');
        $this->doctorB = $this->makeUser('b-rev@test.com', $this->orgA, 'Médico');
        $this->doctorC = $this->makeUser('c-rev@test.com', $this->orgB, 'Médico');
        self::$meiliWheres = [];
    }

    private function makeUser(string $email, Organization $org, string $role): User
    {
        $user = User::factory()->create([
            'email' => $email,
            'is_onboarding_complete' => true,
            'is_active' => true,
            'current_organization_id' => $org->id,
        ]);
        $user->assignRole($role);
        $user->organizations()->attach($org->id);

        return $user;
    }

    private function makePatient(User $doctor, Organization $org, array $attrs = [], array $pivot = []): Patient
    {
        $patient = Patient::factory()->create(array_merge([
            'organization_id' => $org->id,
            'created_by_user_id' => $doctor->id,
            'mobile_phone' => null,
            'home_phone' => null,
            'email' => null,
            'maternal_last_name' => null,
        ], $attrs));

        $patient->doctors()->attach($doctor->id, array_merge([
            'role' => 'owner',
            'access_granted_at' => now(),
        ], $pivot));

        return $patient;
    }

    private function props(User $user, array|string $query): array
    {
        $props = [];
        $url = is_string($query) ? $query : route('v2.patients.index', $query);
        $this->actingAs($user)
            ->get($url)
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$props) {
                $page->component('V2/Patients/Index');
                $props = $page->toArray()['props'];
            });

        return $props;
    }

    private function idsFor(User $user, array|string $query): array
    {
        return collect($this->props($user, $query)['patients']['data'])->pluck('id')->all();
    }

    private function fakeMeili(array $ids, bool $fails = false): void
    {
        $engine = new class($ids, $fails) extends NullEngine
        {
            public function __construct(private array $ids, private bool $fails) {}

            public function search(ScoutBuilder $builder)
            {
                PatientIndexVisibilidadAdversarialTest::$meiliWheres = $builder->wheres;
                if ($this->fails) {
                    throw new \RuntimeException('Meilisearch no responde');
                }

                return ['hits' => $this->ids];
            }

            public function mapIds($results)
            {
                return collect($results['hits'] ?? []);
            }
        };

        app(EngineManager::class)->extend('falso', fn () => $engine);
        config(['scout.driver' => 'falso']);
        app(EngineManager::class)->forgetDrivers();
    }

    private function appointmentToday(?Patient $patient, User $owner, array $attrs = []): Appointment
    {
        [$start] = orgTodayRangeUtc();
        $doctor = \App\Models\Doctor::query()->firstOrCreate(
            ['user_id' => $owner->id],
            ['organization_id' => $owner->current_organization_id, 'first_name' => 'Dr', 'paternal_last_name' => 'Prueba'.$owner->id]
        );

        return Appointment::withoutGlobalScopes()->create(array_merge([
            'user_id' => $owner->id,
            'doctor_id' => $doctor->id,
            'patient_id' => $patient?->id,
            'title' => 'Cita',
            'start' => $start->copy()->addHours(15),
            'end' => $start->copy()->addHours(16),
            'status' => Appointment::STATUS_SCHEDULED,
        ], $attrs));
    }

    /** Cada camino: Meili, tokens, 24 h, id exacto, fecha, teléfono, filtros y día. */
    private function assertInvisibleEverywhere(User $viewer, Patient $hidden, string $name, string $birthDmy, string $phone): void
    {
        $this->fakeMeili([$hidden->id]);
        $this->assertNotContains($hidden->id, $this->idsFor($viewer, ['search' => $name]), 'Meili/tokens por nombre');
        $this->assertNotContains($hidden->id, $this->idsFor($viewer, ['search' => (string) $hidden->id]), 'id exacto');
        $this->assertNotContains($hidden->id, $this->idsFor($viewer, ['search' => $birthDmy]), 'fecha');
        $this->assertNotContains($hidden->id, $this->idsFor($viewer, ['search' => $phone]), 'teléfono');
        $this->assertNotContains($hidden->id, $this->idsFor($viewer, ['search' => $name.' '.$birthDmy]), 'nombre + fecha');
        $this->assertNotContains($hidden->id, $this->idsFor($viewer, ['sex' => $hidden->sex]), 'filtro sexo');
        $this->assertNotContains($hidden->id, $this->idsFor($viewer, ['search' => $name, 'sex' => $hidden->sex]), 'término + filtro');
        $this->assertNotContains($hidden->id, $this->idsFor($viewer, []), 'pacientes del día');

        // Meili caído: respaldo por tokens.
        $this->fakeMeili([], fails: true);
        $this->assertNotContains($hidden->id, $this->idsFor($viewer, ['search' => $name]), 'respaldo tokens');

        // Tocado hace más de 24 h (fuera del complemento «recientes») y Meili lo devuelve.
        Patient::withoutGlobalScopes()->whereKey($hidden->id)->update(['updated_at' => now()->subDays(3)]);
        $this->fakeMeili([$hidden->id]);
        $this->assertNotContains($hidden->id, $this->idsFor($viewer, ['search' => $name]), 'Meili, no reciente');
        $this->assertNotContains($hidden->id, $this->idsFor($viewer, ['search' => $name, 'page' => 2]), 'página 2');
    }

    public function test_paciente_de_otra_organizacion_creado_por_el_mismo_medico_no_aparece(): void
    {
        // El médico A pertenece también a la org B y ahí tiene un paciente propio (creador + pivote). Su org actual es A.
        $this->doctorA->organizations()->attach($this->orgB->id);
        $hidden = $this->makePatient($this->doctorA, $this->orgB, [
            'first_name' => 'Zorbatico', 'paternal_last_name' => 'Cruzado', 'birth_date' => '1970-01-02', 'mobile_phone' => '5599990001',
        ]);
        $this->appointmentToday($hidden, $this->doctorA);
        $mine = $this->makePatient($this->doctorA, $this->orgA, ['first_name' => 'Zorbatico', 'paternal_last_name' => 'Propio']);

        $this->assertInvisibleEverywhere($this->doctorA, $hidden, 'zorbatico', '02/01/1970', '55 9999 0001');
        $this->fakeMeili([$hidden->id, $mine->id]);
        $this->assertSame([$mine->id], $this->idsFor($this->doctorA, ['search' => 'zorbatico']));
        // Meilisearch recibe el filtro de organización.
        $this->assertSame((int) $this->orgA->id, (int) (self::$meiliWheres['organization_id'] ?? 0));
    }

    public function test_administrador_no_ve_otra_organizacion(): void
    {
        $admin = $this->makeUser('admin-rev@test.com', $this->orgA, 'Administrador');
        $hidden = $this->makePatient($this->doctorC, $this->orgB, [
            'first_name' => 'Quelonio', 'paternal_last_name' => 'Ajeno', 'birth_date' => '1971-03-04', 'mobile_phone' => '5599990002',
        ]);
        $this->appointmentToday($hidden, $this->doctorC);
        $sameOrg = $this->makePatient($this->doctorB, $this->orgA, ['first_name' => 'Quelonio', 'paternal_last_name' => 'Mismo']);

        $this->assertInvisibleEverywhere($admin, $hidden, 'quelonio', '04/03/1971', '5599990002');
        $this->fakeMeili([], fails: true);
        $this->assertSame([$sameOrg->id], $this->idsFor($admin, ['search' => 'quelonio']));
    }

    public function test_acceso_temporal_vencido_no_aparece(): void
    {
        $hidden = $this->makePatient($this->doctorB, $this->orgA, [
            'first_name' => 'Vencidito', 'paternal_last_name' => 'Guest', 'birth_date' => '1972-05-06', 'mobile_phone' => '5599990003',
        ]);
        $hidden->doctors()->attach($this->doctorA->id, [
            'role' => 'guest', 'access_granted_at' => now()->subDays(10), 'access_expires_at' => now()->subDay(),
        ]);
        $this->appointmentToday($hidden, $this->doctorA);

        $this->assertInvisibleEverywhere($this->doctorA, $hidden, 'vencidito', '06/05/1972', '5599990003');
    }

    public function test_medico_del_mismo_establecimiento_sin_relacion_no_aparece_ni_con_cita_hoy(): void
    {
        $hidden = $this->makePatient($this->doctorB, $this->orgA, [
            'first_name' => 'Ornitorrinco', 'paternal_last_name' => 'DeB', 'birth_date' => '1973-07-08', 'mobile_phone' => '5599990004',
        ]);
        // Cita hoy registrada a nombre del médico A, sin que A tenga relación con el paciente.
        $this->appointmentToday($hidden, $this->doctorA);

        $this->assertInvisibleEverywhere($this->doctorA, $hidden, 'ornitorrinco', '08/07/1973', '5599990004');
    }

    public function test_asistente_ve_a_los_de_su_medico_y_no_a_otros_ni_con_equipo_dado_de_baja(): void
    {
        $assistant = $this->makeUser('asist-rev@test.com', $this->orgA, 'Asistente');
        DB::table('doctor_team_members')->insert([
            'organization_id' => $this->orgA->id,
            'principal_user_id' => $this->doctorA->id,
            'member_user_id' => $assistant->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $ofA = $this->makePatient($this->doctorA, $this->orgA, ['first_name' => 'Capibara', 'paternal_last_name' => 'DeA']);
        $ofB = $this->makePatient($this->doctorB, $this->orgA, [
            'first_name' => 'Capibara', 'paternal_last_name' => 'DeB', 'birth_date' => '1974-09-10', 'mobile_phone' => '5599990005',
        ]);
        $this->appointmentToday($ofB, $this->doctorB);

        $this->fakeMeili([], fails: true);
        $this->assertSame([$ofA->id], $this->idsFor($assistant, ['search' => 'capibara']));
        $this->assertInvisibleEverywhere($assistant, $ofB, 'capibara', '10/09/1974', '5599990005');

        DB::table('doctor_team_members')->where('member_user_id', $assistant->id)->update(['removed_at' => now()]);
        $this->fakeMeili([], fails: true);
        $this->assertSame([], $this->idsFor($assistant, ['search' => 'capibara']));
    }

    public function test_paciente_borrado_no_aparece(): void
    {
        $hidden = $this->makePatient($this->doctorA, $this->orgA, [
            'first_name' => 'Borradote', 'paternal_last_name' => 'Soft', 'birth_date' => '1975-11-12', 'mobile_phone' => '5599990006',
        ]);
        $this->appointmentToday($hidden, $this->doctorA);
        $hidden->delete();

        $this->assertInvisibleEverywhere($this->doctorA, $hidden, 'borradote', '12/11/1975', '5599990006');
    }

    public function test_prospectos_de_otro_medico_no_aparecen(): void
    {
        $this->appointmentToday(null, $this->doctorB, ['patient_name' => 'Prospecto Ajenisimo']);
        $this->appointmentToday(null, $this->doctorA, ['patient_name' => 'Prospecto Propisimo']);

        $names = collect($this->props($this->doctorA, [])['prospects'])->pluck('name')->all();
        $this->assertSame(['Prospecto Propisimo'], $names);
    }

    public function test_pagina_enorme_no_da_error(): void
    {
        $p = $this->makePatient($this->doctorA, $this->orgA, ['first_name' => 'Paginon', 'sex' => 'F']);
        // Con una cita hoy, el modo «pacientes del día» no está vacío y sí llega a paginar.
        $this->appointmentToday($p, $this->doctorA);
        $big = '99999999999999999999';
        foreach (["/v2/patients?page={$big}", "/v2/patients?sex=F&page={$big}", "/v2/patients?search=paginon&page={$big}"] as $url) {
            $props = $this->props($this->doctorA, $url);
            $this->assertSame([$p->id], collect($props['patients']['data'])->pluck('id')->all(), $url);
            $this->assertSame(1, $props['patients']['current_page'], $url);
        }
    }

    public function test_pagina_fuera_de_rango_o_no_numerica_cae_en_una_pagina_valida(): void
    {
        for ($i = 0; $i < 17; $i++) {
            $this->makePatient($this->doctorA, $this->orgA, ['first_name' => 'Rango', 'sex' => 'F']);
        }

        $last = $this->props($this->doctorA, ['sex' => 'F', 'page' => 50]);
        $this->assertSame(2, $last['patients']['current_page']);
        $this->assertCount(2, $last['patients']['data']);

        foreach (['abc', '0', '-3', '1.5', '2e3'] as $page) {
            $props = $this->props($this->doctorA, '/v2/patients?sex=F&page='.urlencode($page));
            $this->assertContains($props['patients']['current_page'], [1, 2], "page={$page}");
            $this->assertNotEmpty($props['patients']['data'], "page={$page}");
        }
    }

    public function test_parametros_raros_no_rompen(): void
    {
        $this->makePatient($this->doctorA, $this->orgA, ['first_name' => 'Rarito']);
        $this->actingAs($this->doctorA)->get('/v2/patients?search[]=x&sex[]=F&page[]=2&age_group[a]=b')->assertOk();
        $this->actingAs($this->doctorA)->get('/v2/patients?search=%FF%FE%FD')->assertOk();
        $this->actingAs($this->doctorA)->get('/v2/patients?search='.urlencode("' OR '1'='1"))->assertOk();
        $this->actingAs($this->doctorA)->get('/v2/patients?search='.urlencode('%_\\'))->assertOk();
        $this->actingAs($this->doctorA)->get('/v2/patients?search='.urlencode(str_repeat('ñ', 300)))->assertOk();
    }

    public function test_inyeccion_en_termino_no_amplia_resultados(): void
    {
        $this->makePatient($this->doctorB, $this->orgA, ['first_name' => 'Inyectado']);
        $this->fakeMeili([], fails: true);
        foreach (["' OR '1'='1", '%', '_', '%%', "\\", ') OR (1=1'] as $term) {
            $this->assertSame([], $this->idsFor($this->doctorA, ['search' => $term]), "Término: {$term}");
        }
    }

    public function test_tope_de_300_y_aviso(): void
    {
        for ($i = 0; $i < 305; $i++) {
            $this->makePatient($this->doctorA, $this->orgA, ['first_name' => 'Topado', 'paternal_last_name' => 'T'.str_pad((string) $i, 3, '0', STR_PAD_LEFT)]);
        }
        $this->fakeMeili([], fails: true);
        $props = $this->props($this->doctorA, ['search' => 'topado']);
        $this->assertTrue($props['search_truncated']);
        $this->assertSame(300, $props['patients']['total']);
        $this->assertSame(20, $props['patients']['last_page']);

        $last = $this->props($this->doctorA, ['search' => 'topado', 'page' => 25]);
        $this->assertSame(20, $last['patients']['current_page']);
    }

    public function test_sin_n_mas_1_en_busqueda(): void
    {
        $this->fakeMeili([], fails: true);
        $this->makePatient($this->doctorA, $this->orgA, ['first_name' => 'Unico']);
        for ($i = 0; $i < 15; $i++) {
            $this->makePatient($this->doctorA, $this->orgA, ['first_name' => 'Quince']);
        }

        $logs = [];
        $count = function (array $query) use (&$logs): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->doctorA)->get(route('v2.patients.index', $query))->assertOk();
            $log = DB::getQueryLog();
            DB::disableQueryLog();
            $logs[] = collect($log)->map(fn ($q) => substr(preg_replace('/\s+/', ' ', $q['query']), 0, 140))->countBy()->all();

            return count($log);
        };
        // Calentar cachés (permisos, etc.) para que no cuenten en la primera medición.
        $count(['search' => 'unico']);
        $logs = [];
        $one = $count(['search' => 'unico']);
        $fifteen = $count(['search' => 'quince']);
        $this->assertSame($one, $fifteen, 'Las consultas no deben crecer por fila: '.json_encode(array_diff_assoc($logs[1], $logs[0])));
    }

    public function test_consultas_por_pagina_en_modo_dia(): void
    {
        $patients = [];
        for ($i = 0; $i < 15; $i++) {
            $p = $this->makePatient($this->doctorA, $this->orgA, ['first_name' => 'Agenda']);
            $this->appointmentToday($p, $this->doctorA);
        }
        $single = $this->makeUser('single-rev@test.com', $this->orgA, 'Médico');
        $p = $this->makePatient($single, $this->orgA, ['first_name' => 'Agenda']);
        $this->appointmentToday($p, $single);

        $logs = [];
        $measure = function (User $u) use (&$logs): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($u)->get(route('v2.patients.index'))->assertOk();
            $log = DB::getQueryLog();
            DB::disableQueryLog();
            $logs[] = collect($log)->map(fn ($q) => substr(preg_replace('/\s+/', ' ', $q['query']), 0, 140))->countBy()->all();

            return count($log);
        };
        $measure($single);
        $measure($this->doctorA);
        $logs = [];
        $one = $measure($single);
        $fifteen = $measure($this->doctorA);
        // N-3: la zona de la organización se lee una vez, no por renglón.
        $this->assertSame($one, $fifteen, 'Las consultas del modo día no deben crecer por renglón: '.json_encode(array_diff_assoc($logs[1], $logs[0])));
    }

    public function test_grupo_de_edad_con_fecha_de_la_organizacion(): void
    {
        $this->orgA->forceFill(['timezone' => 'America/Mexico_City'])->save();
        // 29-nov 03:00 UTC = 28-nov 21:00 en CDMX.
        Carbon::setTestNow(Carbon::parse('2026-11-29 03:00:00', 'UTC'));
        try {
            $cumpleManana = $this->makePatient($this->doctorA, $this->orgA, ['first_name' => 'Edadito', 'birth_date' => '2008-11-29']);
            $cumpleHoy = $this->makePatient($this->doctorA, $this->orgA, ['first_name' => 'Edadito', 'birth_date' => '2008-11-28']);
            $this->assertSame([$cumpleManana->id], $this->idsFor($this->doctorA, ['age_group' => 'pediatric']));
            $this->assertSame([$cumpleHoy->id], $this->idsFor($this->doctorA, ['age_group' => 'adult']));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_anio_de_dos_digitos_no_queda_en_el_futuro(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-28 12:00:00', 'UTC'));
        try {
            $service = app(PatientSearchService::class);
            // Docstring: «el siglo que no la deja en el futuro». 3-dic-2026 todavía no llega.
            $this->assertSame('1926-12-03', $service->parseBirthDate('3/12/26'));
            $this->assertSame('2026-11-28', $service->parseBirthDate('28/11/26'));
            $this->assertSame('1926-11-29', $service->parseBirthDate('29/11/26'));
            // Año de cuatro dígitos en el futuro: no es fecha de nacimiento.
            $this->assertNull($service->parseBirthDate('03/12/2026'));
            $this->assertNull($service->parseBirthDate('2030-01-01'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_dia_muestra_los_propios_con_cita(): void
    {
        $mine = $this->makePatient($this->doctorA, $this->orgA, ['first_name' => 'Citado']);
        $this->appointmentToday($mine, $this->doctorA);
        $this->assertSame([$mine->id], $this->idsFor($this->doctorA, []));
    }
}
