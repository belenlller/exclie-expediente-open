<?php

namespace Tests\Feature\Clinical;

use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Scout\EngineManager;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\FakeKeysScoutEngine;
use Tests\TestCase;

/**
 * Correcciones de la revisión independiente de prog/arreglos-chicos (2026-11-28): visibilidad de los
 * ids de Scout (B1), parámetros mal formados, orden por columna en el servidor y respaldo en BD de
 * las notas. Datos ficticios.
 */
class ConsultationListReviewTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $owner;

    private User $guest;

    private Doctor $guestDoctor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        Role::findOrCreate('Médico', 'web');
        Permission::findOrCreate('aprobar consulta enfermeria', 'web');
        Role::findByName('Médico', 'web')->givePermissionTo('aprobar consulta enfermeria');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        FakeKeysScoutEngine::$keys = [];
        app(EngineManager::class)->extend('fake-keys', fn () => new FakeKeysScoutEngine);

        $this->org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $this->owner = $this->user('Dra. Titular Ficticia');
        $this->guest = $this->user('Dr. Invitado Ficticio');
        $this->guestDoctor = Doctor::factory()->create([
            'organization_id' => $this->org->id, 'user_id' => $this->guest->id,
            'first_name' => 'Galeno', 'paternal_last_name' => 'Ficticio', 'maternal_last_name' => null,
        ]);
    }

    private function user(string $name): User
    {
        $u = User::factory()->create([
            'is_onboarding_complete' => true, 'is_active' => true,
            'current_organization_id' => $this->org->id, 'name' => $name,
        ]);
        $u->assignRole('Médico');
        $u->organizations()->attach($this->org->id);

        return $u;
    }

    private function patient(string $first, string $last, array $extra = []): Patient
    {
        $p = Patient::factory()->create($extra + [
            'organization_id' => $this->org->id, 'created_by_user_id' => $this->owner->id,
            'first_name' => $first, 'paternal_last_name' => $last, 'maternal_last_name' => null,
            'curp' => null, 'email' => null, 'mobile_phone' => null, 'home_phone' => null,
        ]);
        $p->doctors()->attach($this->owner->id, ['role' => 'owner', 'access_granted_at' => now()]);

        return $p;
    }

    private function consultation(Patient $p, string $when, array $extra = []): Consultation
    {
        return Consultation::factory()->create($extra + [
            'organization_id' => $this->org->id, 'patient_id' => $p->id, 'doctor_id' => $this->guestDoctor->id,
            'created_by_user_id' => $this->guest->id, 'consulted_at' => $when, 'reason' => 'Control general',
        ]);
    }

    /** @return array<int, int> */
    private function ids(array $params, string $route = 'v2.consultations.index', string $prop = 'consultations'): array
    {
        $ids = [];
        $this->actingAs($this->guest)->get(route($route, $params))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$ids, $prop) {
                $page->where($prop.'.data', function ($rows) use (&$ids) {
                    $ids = collect($rows)->pluck('id')->map(fn ($v) => (int) $v)->values()->all();

                    return true;
                })->etc();
            });

        return $ids;
    }

    // ── B1: los ids de Scout pasan por la visibilidad ─────────────────

    public function test_invitado_con_acceso_vencido_no_encuentra_al_paciente_por_scout(): void
    {
        $p = $this->patient('Nombreocultofict', 'Apellidoocultofict', ['curp' => 'XAXX010101HDFFIC09', 'email' => 'oculto@ejemplo.test']);
        $p->doctors()->attach($this->guest->id, ['role' => 'guest', 'access_granted_at' => now()->subDays(10), 'access_expires_at' => now()->subDay()]);
        $c = $this->consultation($p, now()->subDay()->format('Y-m-d H:i:s'));
        // Y una pendiente de aprobación del mismo paciente, capturada por otra persona.
        $nurse = User::factory()->create(['current_organization_id' => $this->org->id, 'name' => 'Enfermería Ficticia']);
        $this->assertNotSame($nurse->id, $this->guestDoctor->id);
        $pending = $this->consultation($p, now()->subDays(2)->format('Y-m-d H:i:s'), ['is_approved' => false, 'created_by' => $nurse->id]);

        // Sin término las dos siguen en sus listas (él las creó), con el paciente oculto.
        $this->actingAs($this->guest)->get(route('v2.consultations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('consultations.data.0.id', $c->id)
                ->where('consultations.data.0.patient', null)
                ->etc());
        $this->assertContains($pending->id, $this->ids([], 'v2.consultations.pending-approval', 'pendingConsultations'));

        // Meilisearch (falso) regresa al paciente para cualquier término: no debe servir de oráculo.
        config(['scout.driver' => 'fake-keys']);
        FakeKeysScoutEngine::$keys = [Patient::class => [$p->id]];
        foreach (['XAXX010101', 'oculto@ejemplo', 'Nombreocultofict', $p->fresh()->public_id] as $term) {
            $this->assertSame([], $this->ids(['search' => $term]), "El término «{$term}» no debe encontrar la consulta");
            $this->assertSame([], $this->ids(['search' => $term], 'v2.consultations.pending-approval', 'pendingConsultations'));
        }
    }

    public function test_con_acceso_vigente_los_ids_de_scout_si_cuentan(): void
    {
        $p = $this->patient('Visiblefict', 'Apellidofict');
        $p->doctors()->attach($this->guest->id, ['role' => 'guest', 'access_granted_at' => now(), 'access_expires_at' => now()->addDay()]);
        $c = $this->consultation($p, now()->subDay()->format('Y-m-d H:i:s'));

        // Un error de dedo que el LIKE no encuentra, pero Meilisearch sí.
        $this->assertSame([], $this->ids(['search' => 'Visiblefixt']));
        config(['scout.driver' => 'fake-keys']);
        FakeKeysScoutEngine::$keys = [Patient::class => [$p->id]];
        $this->assertSame([$c->id], $this->ids(['search' => 'Visiblefixt']));
    }

    // ── Parámetros mal formados ───────────────────────────────────────

    public function test_parametros_mal_formados_no_dan_500_en_las_tres_listas(): void
    {
        $p = $this->patient('Malformadofict', 'Apellidofict');
        $p->doctors()->attach($this->guest->id, ['role' => 'guest', 'access_granted_at' => now()]);
        $this->consultation($p, now()->subDay()->format('Y-m-d H:i:s'));

        $bad = ['search' => ['x'], 'sort' => ['patient'], 'direction' => ['asc'], 'page' => ['2']];
        $this->actingAs($this->guest)->get(route('v2.consultations.index', $bad))->assertOk();
        $this->actingAs($this->guest)->get(route('v2.consultations.pending-approval', $bad))->assertOk();

        $plain = User::factory()->create(['current_organization_id' => null, 'is_onboarding_complete' => true]);
        $this->actingAs($plain)->get(route('v2.files.index', $bad))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('filters.search', '')->etc());
    }

    // ── Orden por columna en el servidor ─────────────────────────────

    public function test_ordena_por_paciente_en_el_servidor_y_conserva_el_orden_al_paginar(): void
    {
        $names = ['Bfict', 'Afict', 'Cfict'];
        $byName = [];
        foreach ($names as $i => $first) {
            $p = $this->patient($first, 'Ordenfict');
            $p->doctors()->attach($this->guest->id, ['role' => 'guest', 'access_granted_at' => now()]);
            $byName[$first] = $this->consultation($p, now()->subDays($i + 1)->format('Y-m-d H:i:s'))->id;
        }

        $this->assertSame([$byName['Afict'], $byName['Bfict'], $byName['Cfict']], $this->ids(['sort' => 'patient', 'direction' => 'asc']));
        $this->assertSame([$byName['Cfict'], $byName['Bfict'], $byName['Afict']], $this->ids(['sort' => 'patient', 'direction' => 'desc']));

        $this->actingAs($this->guest)->get(route('v2.consultations.index', ['sort' => 'patient', 'direction' => 'asc', 'search' => 'ordenfict']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.sort', 'patient')
                ->where('filters.direction', 'asc')
                ->where('consultations.total', 3)
                ->etc());
    }

    public function test_el_orden_se_conserva_en_los_enlaces_de_pagina(): void
    {
        $p = $this->patient('Paginafict', 'Apellidofict');
        $p->doctors()->attach($this->guest->id, ['role' => 'guest', 'access_granted_at' => now()]);
        for ($i = 1; $i <= 16; $i++) {
            $this->consultation($p, now()->subDays($i)->format('Y-m-d H:i:s'));
        }

        $this->actingAs($this->guest)->get(route('v2.consultations.index', ['sort' => 'consulted_at', 'direction' => 'asc', 'search' => 'paginafict']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('consultations.next_page_url', fn ($url) => str_contains((string) $url, 'sort=consulted_at')
                    && str_contains((string) $url, 'direction=asc') && str_contains((string) $url, 'search=paginafict'))
                ->etc());
    }

    public function test_columna_o_direccion_fuera_de_la_lista_blanca_cae_al_orden_por_fecha(): void
    {
        $p = $this->patient('Blancafict', 'Apellidofict');
        $p->doctors()->attach($this->guest->id, ['role' => 'guest', 'access_granted_at' => now()]);
        $old = $this->consultation($p, now()->subDays(5)->format('Y-m-d H:i:s'));
        $new = $this->consultation($p, now()->subDay()->format('Y-m-d H:i:s'));

        $this->actingAs($this->guest)->get(route('v2.consultations.index', ['sort' => 'id; drop table x', 'direction' => 'sideways']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.sort', null)
                ->where('filters.direction', 'desc')
                ->where('consultations.data.0.id', $new->id)
                ->where('consultations.data.1.id', $old->id)
                ->etc());
    }

    public function test_un_paciente_oculto_no_revela_su_nombre_por_la_posicion(): void
    {
        $visible = $this->patient('Zzzvisiblefict', 'Apellidofict');
        $visible->doctors()->attach($this->guest->id, ['role' => 'guest', 'access_granted_at' => now()]);
        $hidden = $this->patient('Aaaocultofict', 'Apellidofict');
        $hidden->doctors()->attach($this->guest->id, ['role' => 'guest', 'access_granted_at' => now()->subDays(9), 'access_expires_at' => now()->subDay()]);
        $cv = $this->consultation($visible, now()->subDays(2)->format('Y-m-d H:i:s'));
        $ch = $this->consultation($hidden, now()->subDay()->format('Y-m-d H:i:s'));

        // Ascendente: el oculto ordena como vacío (primero), no como «Aaa…» por su nombre real;
        // descendente, último. En ambos casos su posición no depende de su nombre.
        $this->assertSame([$ch->id, $cv->id], $this->ids(['sort' => 'patient', 'direction' => 'asc']));
        $this->assertSame([$cv->id, $ch->id], $this->ids(['sort' => 'patient', 'direction' => 'desc']));
    }

    // ── Respaldo en BD de las notas cuando Meilisearch no responde ──────

    public function test_con_meilisearch_caido_tambien_busca_en_las_notas(): void
    {
        $p = $this->patient('Notasfict', 'Apellidofict');
        $p->doctors()->attach($this->guest->id, ['role' => 'guest', 'access_granted_at' => now()]);
        $c = $this->consultation($p, now()->subDay()->format('Y-m-d H:i:s'), [
            'subjective' => 'Refiere palabraunicasubjetiva', 'assessment' => 'Valoración palabraunicaanalisis',
            'plan' => 'Indicar palabraunicaplan',
        ]);

        config(['scout.driver' => 'meilisearch', 'scout.meilisearch.host' => 'http://127.0.0.1:9']);
        foreach (['palabraunicasubjetiva', 'palabraunicaanalisis', 'palabraunicaplan'] as $term) {
            $this->assertSame([$c->id], $this->ids(['search' => $term]), "Con Meilisearch caído, «{$term}» debe encontrarse en BD");
        }
    }
}
