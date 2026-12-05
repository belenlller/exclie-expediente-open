<?php

namespace Tests\Feature\Clinical;

use App\Models\Consultation;
use App\Models\ConsultationDiagnosis;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Las listas de Consultas y de Pendientes buscan en el servidor (recorrido 2026-11-28): antes
 * filtraban en el navegador solo las 15 filas de la primera página. Datos ficticios.
 */
class ConsultationListSearchTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $doctorUser;

    private Doctor $doctor;

    private User $otherUser;

    private Doctor $otherDoctor;

    private User $nurse;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutVite();

        Role::findOrCreate('Médico', 'web');
        Permission::findOrCreate('aprobar consulta enfermeria', 'web');
        Role::findByName('Médico', 'web')->givePermissionTo('aprobar consulta enfermeria');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        [$this->doctorUser, $this->doctor] = $this->makeDoctor('Dra. Ficticia Uno');
        [$this->otherUser, $this->otherDoctor] = $this->makeDoctor('Dr. Ficticio Dos');
        $this->nurse = User::factory()->create(['current_organization_id' => $this->org->id, 'name' => 'Enfermería Ficticia']);
    }

    /** @return array{0: User, 1: Doctor} */
    private function makeDoctor(string $name): array
    {
        $user = User::factory()->create([
            'is_onboarding_complete' => true, 'is_active' => true,
            'current_organization_id' => $this->org->id, 'name' => $name,
        ]);
        $user->assignRole('Médico');
        $user->organizations()->attach($this->org->id);
        $doctor = Doctor::factory()->create([
            'organization_id' => $this->org->id, 'user_id' => $user->id,
            'first_name' => 'Galeno', 'paternal_last_name' => 'Ficticio', 'maternal_last_name' => null,
        ]);

        return [$user, $doctor];
    }

    private function patientFor(User $owner, string $firstName, string $lastName = 'Apellidoficticio'): Patient
    {
        $patient = Patient::factory()->create([
            'organization_id' => $this->org->id, 'created_by_user_id' => $owner->id,
            'first_name' => $firstName, 'paternal_last_name' => $lastName, 'maternal_last_name' => null,
            'curp' => null, 'email' => null, 'mobile_phone' => null, 'home_phone' => null,
        ]);
        $patient->doctors()->attach($owner->id, ['role' => 'owner', 'access_granted_at' => now()]);

        return $patient;
    }

    private function consultation(User $owner, Doctor $doctor, Patient $patient, string $when, array $extra = []): Consultation
    {
        return Consultation::factory()->create($extra + [
            'organization_id' => $this->org->id, 'patient_id' => $patient->id, 'doctor_id' => $doctor->id,
            'created_by_user_id' => $owner->id, 'consulted_at' => $when, 'reason' => 'Control general',
        ]);
    }

    /** 15 consultas recientes de relleno y una vieja (página 2) con el paciente buscado. */
    private function seedTwoPages(): Consultation
    {
        $filler = $this->patientFor($this->doctorUser, 'Relleno');
        for ($i = 1; $i <= 15; $i++) {
            $this->consultation($this->doctorUser, $this->doctor, $filler, now()->subDays($i)->format('Y-m-d H:i:s'));
        }
        $target = $this->patientFor($this->doctorUser, 'Zuleikaficticia');

        return $this->consultation($this->doctorUser, $this->doctor, $target, now()->subDays(60)->format('Y-m-d H:i:s'));
    }

    public function test_sin_busqueda_la_consulta_vieja_queda_en_la_pagina_dos(): void
    {
        $old = $this->seedTwoPages();

        $this->actingAs($this->doctorUser)->get(route('v2.consultations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/Consultations/Index')
                ->where('consultations.total', 16)
                ->where('consultations.data', fn ($rows) => ! collect($rows)->pluck('id')->contains($old->id)));
    }

    public function test_un_termino_que_solo_esta_en_la_pagina_dos_aparece(): void
    {
        $old = $this->seedTwoPages();

        $this->actingAs($this->doctorUser)->get(route('v2.consultations.index', ['search' => 'zuleikaficticia']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/Consultations/Index')
                ->where('filters.search', 'zuleikaficticia')
                ->where('consultations.total', 1)
                ->where('consultations.data.0.id', $old->id));
    }

    public function test_busca_por_diagnostico_y_por_medico(): void
    {
        $old = $this->seedTwoPages();
        ConsultationDiagnosis::create([
            'consultation_id' => $old->id, 'code_system' => 'custom', 'code' => 'ZZ99',
            'description' => 'Padecimientoficticio de prueba', 'is_primary' => true,
        ]);

        $this->actingAs($this->doctorUser)->get(route('v2.consultations.index', ['search' => 'padecimientoficticio']))
            ->assertInertia(fn (Assert $page) => $page->where('consultations.total', 1)->where('consultations.data.0.id', $old->id));

        // «Galeno Ficticio» es el médico de las 16.
        $this->actingAs($this->doctorUser)->get(route('v2.consultations.index', ['search' => 'galeno ficticio']))
            ->assertInertia(fn (Assert $page) => $page->where('consultations.total', 16));
    }

    public function test_la_paginacion_conserva_el_termino(): void
    {
        $patient = $this->patientFor($this->doctorUser, 'Zuleikaficticia');
        for ($i = 1; $i <= 17; $i++) {
            $this->consultation($this->doctorUser, $this->doctor, $patient, now()->subDays($i)->format('Y-m-d H:i:s'));
        }

        $this->actingAs($this->doctorUser)->get(route('v2.consultations.index', ['search' => 'zuleikaficticia']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('consultations.total', 17)
                ->where('consultations.last_page', 2)
                ->where('consultations.next_page_url', fn ($url) => str_contains((string) $url, 'search=zuleikaficticia')));

        $this->actingAs($this->doctorUser)->get(route('v2.consultations.index', ['search' => 'zuleikaficticia', 'page' => 2]))
            ->assertInertia(fn (Assert $page) => $page->where('consultations.current_page', 2)->has('consultations.data', 2));
    }

    public function test_un_medico_no_ve_consultas_que_no_le_tocan(): void
    {
        $this->seedTwoPages();
        $foreign = $this->patientFor($this->otherUser, 'Zuleikaficticia', 'Ajeno');
        $foreignConsultation = $this->consultation($this->otherUser, $this->otherDoctor, $foreign, now()->format('Y-m-d H:i:s'));

        $this->actingAs($this->doctorUser)->get(route('v2.consultations.index', ['search' => 'zuleikaficticia']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('consultations.total', 1)
                ->where('consultations.data', fn ($rows) => ! collect($rows)->pluck('id')->contains($foreignConsultation->id)));
    }

    public function test_si_meilisearch_no_responde_busca_en_la_base(): void
    {
        $old = $this->seedTwoPages();
        // Puerto sin servicio: Scout lanza error y la búsqueda sigue por BD.
        config(['scout.driver' => 'meilisearch', 'scout.meilisearch.host' => 'http://127.0.0.1:9']);
        Log::spy();

        $this->actingAs($this->doctorUser)->get(route('v2.consultations.index', ['search' => 'zuleikaficticia']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('consultations.total', 1)
                ->where('consultations.data.0.id', $old->id));

        Log::shouldHaveReceived('warning')->withArgs(fn ($msg) => str_contains((string) $msg, 'Scout no respondió'))->atLeast()->once();
    }

    public function test_un_termino_de_una_letra_no_filtra(): void
    {
        $this->seedTwoPages();

        $this->actingAs($this->doctorUser)->get(route('v2.consultations.index', ['search' => 'z']))
            ->assertInertia(fn (Assert $page) => $page->where('consultations.total', 16)->where('filters.search', ''));
    }

    public function test_los_comodines_de_like_se_buscan_literales(): void
    {
        $this->seedTwoPages();

        $this->actingAs($this->doctorUser)->get(route('v2.consultations.index', ['search' => '%%']))
            ->assertInertia(fn (Assert $page) => $page->where('consultations.total', 0));
    }

    // ── Pendientes de aprobación ─────────────────────────────

    private function pending(Doctor $doctor, Patient $patient, string $createdAt): Consultation
    {
        $c = Consultation::factory()->create([
            'organization_id' => $this->org->id, 'patient_id' => $patient->id, 'doctor_id' => $doctor->id,
            'created_by_user_id' => $this->nurse->id, 'created_by' => $this->nurse->id, 'is_approved' => false,
            'consulted_at' => $createdAt, 'reason' => 'Toma de signos',
        ]);
        $c->forceFill(['created_at' => $createdAt])->saveQuietly();

        return $c;
    }

    private function seedPendingTwoPages(): Consultation
    {
        $filler = $this->patientFor($this->doctorUser, 'Relleno');
        for ($i = 1; $i <= 15; $i++) {
            $this->pending($this->doctor, $filler, now()->subDays($i)->format('Y-m-d H:i:s'));
        }
        $target = $this->patientFor($this->doctorUser, 'Zuleikaficticia');

        return $this->pending($this->doctor, $target, now()->subDays(60)->format('Y-m-d H:i:s'));
    }

    public function test_pendientes_un_termino_de_la_pagina_dos_aparece(): void
    {
        $old = $this->seedPendingTwoPages();

        $this->actingAs($this->doctorUser)->get(route('v2.consultations.pending-approval'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/Consultations/PendingApproval')
                ->where('pendingConsultations.total', 16)
                ->where('pendingConsultations.data', fn ($rows) => ! collect($rows)->pluck('id')->contains($old->id)));

        $this->actingAs($this->doctorUser)->get(route('v2.consultations.pending-approval', ['search' => 'zuleikaficticia']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.search', 'zuleikaficticia')
                ->where('pendingConsultations.total', 1)
                ->where('pendingConsultations.data.0.id', $old->id));
    }

    public function test_pendientes_busca_por_quien_la_creo(): void
    {
        $this->seedPendingTwoPages();

        $this->actingAs($this->doctorUser)->get(route('v2.consultations.pending-approval', ['search' => 'enfermería ficticia']))
            ->assertInertia(fn (Assert $page) => $page->where('pendingConsultations.total', 16));
    }

    public function test_pendientes_un_medico_no_ve_las_de_otro(): void
    {
        $this->seedPendingTwoPages();
        $foreign = $this->patientFor($this->otherUser, 'Zuleikaficticia', 'Ajeno');
        $foreignPending = $this->pending($this->otherDoctor, $foreign, now()->format('Y-m-d H:i:s'));

        $this->actingAs($this->doctorUser)->get(route('v2.consultations.pending-approval', ['search' => 'zuleikaficticia']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('pendingConsultations.total', 1)
                ->where('pendingConsultations.data', fn ($rows) => ! collect($rows)->pluck('id')->contains($foreignPending->id)));
    }
}
