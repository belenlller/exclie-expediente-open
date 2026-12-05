<?php

namespace Tests\Feature\Clinical;

use App\Domain\Identity\Services\PatientSearchService;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Scout\Builder as ScoutBuilder;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\NullEngine;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Lista de pacientes (/v2/patients) gobernada por el término de la barra superior: búsqueda por nombre, teléfono y
 * fecha de nacimiento, visibilidad por médico, paginación con término y filtros de sexo y grupo de edad.
 * Datos ficticios.
 */
class PatientIndexListTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $doctorA;

    private User $doctorB;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Super Admin', 'Administrador', 'Médico', 'Asistente', 'Paciente'] as $name) {
            Role::findOrCreate($name);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->organization = Organization::create([
            'name' => 'Org de prueba',
            'slug' => 'org-prueba-lista',
            'status' => 'active',
        ]);

        $this->doctorA = $this->makeDoctor('a-lista@test.com');
        $this->doctorB = $this->makeDoctor('b-lista@test.com');
    }

    private function makeDoctor(string $email): User
    {
        $user = User::factory()->create([
            'email' => $email,
            'is_onboarding_complete' => true,
            'is_active' => true,
            'current_organization_id' => $this->organization->id,
        ]);
        $user->assignRole('Médico');
        $user->organizations()->attach($this->organization->id);

        return $user;
    }

    private function makePatientFor(User $doctor, array $attrs = []): Patient
    {
        $patient = Patient::factory()->create(array_merge([
            'organization_id' => $this->organization->id,
            'created_by_user_id' => $doctor->id,
            'mobile_phone' => null,
            'home_phone' => null,
            'email' => null,
        ], $attrs));

        $patient->doctors()->attach($doctor->id, [
            'role' => 'owner',
            'access_granted_at' => now(),
        ]);

        return $patient;
    }

    private function idsFor(User $user, array $query): array
    {
        $ids = [];
        $this->actingAs($user)
            ->get(route('v2.patients.index', $query))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$ids) {
                $page->component('V2/Patients/Index');
                $ids = collect($page->toArray()['props']['patients']['data'])->pluck('id')->all();
            });

        return $ids;
    }

    /** Motor de Scout falso: devuelve los ids dados (como Meilisearch) o lanza una excepción (Meilisearch caído). */
    private function fakeMeili(array $ids, bool $fails = false): void
    {
        $engine = new class($ids, $fails) extends NullEngine
        {
            public function __construct(private array $ids, private bool $fails) {}

            public function search(ScoutBuilder $builder)
            {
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

    public function test_candidatos_de_meilisearch_se_recortan_con_visibilidad_y_conservan_su_orden(): void
    {
        $ajeno = $this->makePatientFor($this->doctorB, ['first_name' => 'Meili', 'paternal_last_name' => 'Ajeno']);
        $segundo = $this->makePatientFor($this->doctorA, ['first_name' => 'Meili', 'paternal_last_name' => 'Zeta']);
        $primero = $this->makePatientFor($this->doctorA, ['first_name' => 'Meili', 'paternal_last_name' => 'Alfa']);
        // Que no cuenten como «tocados en las últimas 24 h», que van antes que Meilisearch.
        Patient::withoutGlobalScopes()->whereKey([$ajeno->id, $segundo->id, $primero->id])->update(['updated_at' => now()->subDays(3)]);

        // Meilisearch los da en este orden (relevancia), con el ajeno en medio.
        $this->fakeMeili([$segundo->id, $ajeno->id, $primero->id]);

        $this->assertSame([$segundo->id, $primero->id], $this->idsFor($this->doctorA, ['search' => 'mely']));
    }

    public function test_si_meilisearch_falla_se_busca_por_tokens(): void
    {
        $match = $this->makePatientFor($this->doctorA, ['first_name' => 'Respaldo', 'paternal_last_name' => 'Tokens']);
        $this->makePatientFor($this->doctorB, ['first_name' => 'Respaldo', 'paternal_last_name' => 'Tokens']);

        $this->fakeMeili([], fails: true);

        $this->assertSame([$match->id], $this->idsFor($this->doctorA, ['search' => 'respaldo']));
    }

    public function test_busca_por_nombre(): void
    {
        $match = $this->makePatientFor($this->doctorA, ['first_name' => 'Ximena', 'paternal_last_name' => 'Quiroga']);
        $this->makePatientFor($this->doctorA, ['first_name' => 'Rodrigo', 'paternal_last_name' => 'Fuentes']);

        $this->assertSame([$match->id], $this->idsFor($this->doctorA, ['search' => 'quiroga ximena']));
    }

    public function test_busca_por_telefono_con_espacios_y_guiones(): void
    {
        $match = $this->makePatientFor($this->doctorA, ['first_name' => 'Tel', 'mobile_phone' => '(55) 1234-5678']);
        $this->makePatientFor($this->doctorA, ['first_name' => 'Otro', 'mobile_phone' => '3398765432']);

        $this->assertSame([$match->id], $this->idsFor($this->doctorA, ['search' => '55 1234 5678']));
        $this->assertSame([$match->id], $this->idsFor($this->doctorA, ['search' => '55-1234-5678']));
        $this->assertSame([$match->id], $this->idsFor($this->doctorA, ['search' => '5512345678']));
    }

    public function test_busca_por_fecha_de_nacimiento_en_tres_formatos(): void
    {
        $match = $this->makePatientFor($this->doctorA, ['first_name' => 'Fecha', 'birth_date' => '1984-08-03']);
        $this->makePatientFor($this->doctorA, ['first_name' => 'Fecha', 'birth_date' => '1984-03-08']);

        foreach (['03/08/1984', '3-8-84', '1984-08-03'] as $term) {
            $this->assertSame([$match->id], $this->idsFor($this->doctorA, ['search' => $term]), "Formato: {$term}");
        }
    }

    public function test_fecha_de_nacimiento_junto_con_nombre(): void
    {
        $match = $this->makePatientFor($this->doctorA, ['first_name' => 'Lucía', 'paternal_last_name' => 'Ibarra', 'birth_date' => '1990-01-15']);
        $this->makePatientFor($this->doctorA, ['first_name' => 'Lucía', 'paternal_last_name' => 'Ibarra', 'birth_date' => '1991-01-15']);
        $this->makePatientFor($this->doctorA, ['first_name' => 'Marta', 'paternal_last_name' => 'Ibarra', 'birth_date' => '1990-01-15']);

        $this->assertSame([$match->id], $this->idsFor($this->doctorA, ['search' => 'lucia 15/01/1990']));
    }

    public function test_un_medico_no_ve_pacientes_que_no_le_tocan(): void
    {
        $mine = $this->makePatientFor($this->doctorA, ['first_name' => 'Compartido', 'paternal_last_name' => 'Nombre', 'birth_date' => '1980-05-05', 'mobile_phone' => '5511112222']);
        $this->makePatientFor($this->doctorB, ['first_name' => 'Compartido', 'paternal_last_name' => 'Nombre', 'birth_date' => '1980-05-05', 'mobile_phone' => '5511112222']);

        $this->assertSame([$mine->id], $this->idsFor($this->doctorA, ['search' => 'compartido']));
        $this->assertSame([$mine->id], $this->idsFor($this->doctorA, ['search' => '05/05/1980']));
        $this->assertSame([$mine->id], $this->idsFor($this->doctorA, ['search' => '5511112222']));
        // Por id interno exacto tampoco aparece el ajeno.
        $ajeno = Patient::withoutGlobalScopes()->where('created_by_user_id', $this->doctorB->id)->value('id');
        $this->assertSame([], $this->idsFor($this->doctorA, ['search' => (string) $ajeno]));
        // Con filtros y sin término, tampoco.
        $this->assertSame([$mine->id], $this->idsFor($this->doctorA, ['sex' => $mine->sex]));
    }

    public function test_paginacion_con_termino(): void
    {
        for ($i = 0; $i < 18; $i++) {
            $this->makePatientFor($this->doctorA, ['first_name' => 'Paginado', 'paternal_last_name' => 'Prueba'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)]);
        }

        $first = null;
        $this->actingAs($this->doctorA)
            ->get(route('v2.patients.index', ['search' => 'paginado']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('patients.total', 18)
                ->where('patients.current_page', 1)
                ->where('patients.last_page', 2)
                ->has('patients.data', 15)
                ->where('filters.search', 'paginado')
                ->where('search_truncated', false)
                ->where('patients.next_page_url', fn ($url) => str_contains((string) $url, 'search=paginado') && str_contains((string) $url, 'page=2'))
            );

        $page1 = $this->idsFor($this->doctorA, ['search' => 'paginado']);
        $page2 = $this->idsFor($this->doctorA, ['search' => 'paginado', 'page' => 2]);
        $this->assertCount(3, $page2);
        $this->assertSame([], array_intersect($page1, $page2));
    }

    public function test_filtros_de_sexo_y_grupo_de_edad(): void
    {
        $nina = $this->makePatientFor($this->doctorA, ['first_name' => 'Filtro', 'sex' => 'F', 'birth_date' => now()->subYears(8)->toDateString()]);
        $mujer = $this->makePatientFor($this->doctorA, ['first_name' => 'Filtro', 'sex' => 'F', 'birth_date' => now()->subYears(40)->toDateString()]);
        $hombreMayor = $this->makePatientFor($this->doctorA, ['first_name' => 'Filtro', 'sex' => 'M', 'birth_date' => now()->subYears(70)->toDateString()]);

        $sorted = fn (array $ids) => collect($ids)->sort()->values()->all();

        // Sin término: los filtros solos listan a todos los pacientes visibles que cumplen.
        $this->assertSame($sorted([$nina->id, $mujer->id]), $sorted($this->idsFor($this->doctorA, ['sex' => 'F'])));
        $this->assertSame([$nina->id], $this->idsFor($this->doctorA, ['age_group' => 'pediatric']));
        $this->assertSame([$mujer->id], $this->idsFor($this->doctorA, ['age_group' => 'adult']));
        $this->assertSame([$hombreMayor->id], $this->idsFor($this->doctorA, ['age_group' => 'senior']));
        // Con término, los filtros se combinan con la búsqueda.
        $this->assertSame([$mujer->id], $this->idsFor($this->doctorA, ['search' => 'filtro', 'sex' => 'F', 'age_group' => 'adult']));
    }

    public function test_filtro_de_tipo_de_sangre_ya_no_existe_y_la_url_vieja_no_rompe(): void
    {
        $a = $this->makePatientFor($this->doctorA, ['first_name' => 'Sangre', 'blood_type' => 'O+']);
        $b = $this->makePatientFor($this->doctorA, ['first_name' => 'Sangre', 'blood_type' => 'A-']);

        $this->actingAs($this->doctorA)
            ->get('/v2/patients?search=sangre&blood_type=O%2B&tipo_sangre=A-&sex=X&age_group=nada&page=abc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/Patients/Index')
                ->where('patients.total', 2)
                ->where('filters', ['search' => 'sangre', 'sex' => null, 'age_group' => null])
                ->missing('filters.blood_type')
            );

        $ids = $this->idsFor($this->doctorA, ['search' => 'sangre', 'blood_type' => 'O+']);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $ids);
    }

    public function test_sin_termino_ni_filtros_sigue_en_pacientes_del_dia(): void
    {
        $this->makePatientFor($this->doctorA, ['first_name' => 'SinCita']);

        $this->actingAs($this->doctorA)
            ->get(route('v2.patients.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('patients.total', 0)
                ->where('filters.search', '')
                ->has('prospects')
            );
    }

    public function test_la_fila_trae_sexo_y_fecha_de_nacimiento(): void
    {
        $patient = $this->makePatientFor($this->doctorA, ['first_name' => 'Sexo']);

        $this->actingAs($this->doctorA)
            ->get(route('v2.patients.index', ['search' => 'sexo']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('patients.data.0.id', $patient->id)
                ->where('patients.data.0.sex', $patient->sex)
                ->where('patients.data.0.birth_date', $patient->birth_date->format('Y-m-d'))
            );
    }

    public function test_interpreta_fechas_habituales_en_mexico(): void
    {
        $service = app(PatientSearchService::class);

        $this->assertSame('1984-08-03', $service->parseBirthDate('03/08/1984'));
        $this->assertSame('1984-08-03', $service->parseBirthDate('3-8-84'));
        $this->assertSame('1984-08-03', $service->parseBirthDate('1984-08-03'));
        $this->assertSame('1984-08-03', $service->parseBirthDate('3.8.1984'));
        $this->assertSame('2010-12-01', $service->parseBirthDate('1/12/10'));
        $this->assertNull($service->parseBirthDate('31/02/1990'));
        $this->assertNull($service->parseBirthDate('5512345678'));
        $this->assertNull($service->parseBirthDate('55-1234-5678'));
        $this->assertSame(['text' => 'ana', 'birth_date' => '1984-08-03'], $service->parse('ana 03/08/1984'));
    }
}
