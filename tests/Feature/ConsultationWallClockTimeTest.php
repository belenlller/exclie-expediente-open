<?php

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * consulted_at es hora de pared del consultorio. Bug 2026-06 → 2026-10-14: se serializaba con 'Z',
 * Editar la convertía a la zona del navegador y cada edición la recorría −6 h.
 */
class ConsultationWallClockTimeTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $doctor;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        Role::findOrCreate('Médico', 'web');
        Permission::findOrCreate('editar consulta', 'web');
        Role::findByName('Médico', 'web')->givePermissionTo('editar consulta');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $this->doctor = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
        $this->doctor->assignRole('Médico');
        $this->doctor->organizations()->attach($this->org->id);
        $this->patient = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id]);
        $this->patient->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);
    }

    private function consultation(string $consultedAt): Consultation
    {
        return Consultation::factory()->create([
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'created_by_user_id' => $this->doctor->id, 'consulted_at' => $consultedAt,
        ]);
    }

    public function test_se_serializa_sin_zona_para_que_el_navegador_la_lea_como_local(): void
    {
        $c = $this->consultation('2026-10-10 13:09:00');

        $this->assertSame('2026-10-10T13:09:00', $c->toArray()['consulted_at']);
        $this->actingAs($this->doctor)
            ->get(route('v2.consultations.edit', $c))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('consultation.consulted_at', '2026-10-10T13:09:00'));
    }

    public function test_editar_y_guardar_conserva_la_hora(): void
    {
        $c = $this->consultation('2026-10-10 13:09:00');

        // Lo que manda Edit.vue: la hora de pared tal cual (datetime-local).
        $this->actingAs($this->doctor)->put(route('v2.consultations.update', $c), [
            'patient_id' => $c->patient_id,
            'consulted_at' => '2026-10-10T13:09',
            'plan' => 'PLAN',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('2026-10-10 13:09:00', DB::table('consultations')->where('id', $c->id)->value('consulted_at'));
    }

    private function versionWith(Consultation $c, string $consultedAtSnapshot): void
    {
        DB::table('consultation_versions')->insert([
            'consultation_id' => $c->id, 'version' => 1,
            'snapshot' => json_encode(['id' => $c->id, 'consulted_at' => $consultedAtSnapshot]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_restaura_solo_los_recorridos_exactos_de_seis_horas(): void
    {
        $once = $this->consultation('2026-10-10 07:09:00');      // editada una vez: −6 h
        $this->versionWith($once, '2026-10-10T13:09:00.000000Z');
        $twice = $this->consultation('2026-10-12 01:28:00');     // dos veces: −12 h
        $this->versionWith($twice, '2026-10-12T13:28:00.000000Z');
        $manual = $this->consultation('2026-10-12 12:00:00');    // cambio hecho a propósito
        $this->versionWith($manual, '2026-10-12T13:28:00.000000Z');
        $seconds = $this->consultation('2026-06-24 16:56:00');   // original con segundos
        $this->versionWith($seconds, '2026-06-24T22:56:47.000000Z');
        $ok = $this->consultation('2026-10-13 18:00:00');        // sin cambio
        $this->versionWith($ok, '2026-10-13T18:00:00.000000Z');

        $dir = storage_path('framework/testing/restaurar-hora');

        $this->artisan('exclie:datos:restaurar-hora-consultas', ['--dir' => $dir])->assertSuccessful();
        $this->assertSame('2026-10-10 07:09:00', DB::table('consultations')->where('id', $once->id)->value('consulted_at'), 'El ensayo no escribe');

        $this->artisan('exclie:datos:restaurar-hora-consultas', ['--apply' => true, '--dir' => $dir])->assertSuccessful();

        $value = fn ($c) => DB::table('consultations')->where('id', $c->id)->value('consulted_at');
        $this->assertSame('2026-10-10 13:09:00', $value($once));
        $this->assertSame('2026-10-12 13:28:00', $value($twice));
        $this->assertSame('2026-10-12 12:00:00', $value($manual));
        $this->assertSame('2026-10-13 18:00:00', $value($ok));
        $this->assertSame('2026-06-24 22:56:47', $value($seconds));

        $this->assertSame(3, DB::table('audit_logs')->where('action', 'consultation.time_restored')->count());
        $this->assertSame(2, DB::table('consultation_versions')->where('consultation_id', $once->id)->count());
        $prev = json_decode(DB::table('consultation_versions')->where('consultation_id', $once->id)->orderByDesc('id')->value('snapshot'), true);
        $this->assertSame('2026-10-10 07:09:00', $prev['consulted_at']);

        // Idempotente: una segunda corrida ya no encuentra nada que restaurar.
        $this->artisan('exclie:datos:restaurar-hora-consultas', ['--apply' => true, '--dir' => $dir])->assertSuccessful();
        $this->assertSame(3, DB::table('audit_logs')->where('action', 'consultation.time_restored')->count());
    }
}
