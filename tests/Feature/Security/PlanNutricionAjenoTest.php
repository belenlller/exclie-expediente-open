<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\DoctorTeamMember;
use App\Models\NutritionPlan;
use App\Models\NutritionPlanDay;
use App\Models\NutritionPlanItem;
use App\Models\NutritionPlanMeal;
use App\Models\NutritionRecipe;
use App\Models\NutritionTemplate;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Revisión de seguridad 2026-11-23: los planes de alimentación de otro médico de la misma organización (fuera de su
 * equipo) no se recalculan, copian a plantilla ni se les cambia una comida por id. Antes esas rutas solo revisaban la
 * organización, y el cambio de receta ni siquiera revisaba que la comida fuera del plan de la URL. Datos ficticios.
 */
class PlanNutricionAjenoTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $medicoA;

    private NutritionPlan $planA;

    private NutritionPlanMeal $comidaA;

    private NutritionPlan $planAjeno;

    private NutritionPlanMeal $comidaAjena;

    private NutritionRecipe $recetaA;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        Role::findOrCreate('Médico', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        $this->org = Organization::create(['name' => 'Clínica', 'slug' => 'clinica-'.uniqid(), 'status' => 'active']);
        $this->org->forceFill(['diets_enabled' => true])->save();

        $this->medicoA = $this->medico('a');
        $medicoC = $this->medico('c');

        [$this->planA, $this->comidaA] = $this->plan($this->medicoA);
        [$this->planAjeno, $this->comidaAjena] = $this->plan($medicoC);

        $this->recetaA = NutritionRecipe::create([
            'organization_id' => $this->org->id, 'name' => 'Avena', 'created_by_user_id' => $this->medicoA->id, 'is_active' => true,
        ]);
    }

    private function medico(string $sufijo): User
    {
        $u = User::factory()->create(['email' => "nutri-{$sufijo}@example.test", 'is_onboarding_complete' => true,
            'is_active' => true, 'current_organization_id' => $this->org->id]);
        $u->assignRole('Médico');
        $u->organizations()->attach($this->org->id);

        return $u;
    }

    /** @return array{0: NutritionPlan, 1: NutritionPlanMeal} */
    private function plan(User $medico): array
    {
        $paciente = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $medico->id]);
        $paciente->doctors()->attach($medico->id, ['role' => 'owner', 'access_granted_at' => now()]);

        $plan = NutritionPlan::create([
            'organization_id' => $this->org->id, 'patient_id' => $paciente->id, 'created_by_user_id' => $medico->id,
            'title' => 'Plan semanal', 'starts_on' => '2026-11-23', 'ends_on' => '2026-11-29',
        ]);
        $dia = NutritionPlanDay::create(['plan_id' => $plan->id, 'day_date' => '2026-11-23', 'day_of_week' => 1]);
        $comida = NutritionPlanMeal::create(['plan_day_id' => $dia->id, 'meal_code' => 'breakfast']);
        NutritionPlanItem::create(['plan_meal_id' => $comida->id, 'item_type' => 'food', 'quantity' => 1, 'unit' => 'pieza', 'notes' => 'original']);

        return [$plan, $comida];
    }

    public function test_no_cambia_la_comida_de_otro_plan_desde_el_propio(): void
    {
        $this->actingAs($this->medicoA)
            ->putJson(route('nutrition.plans.meals.swap-recipe', [$this->planA, $this->comidaAjena]), ['recipe_id' => $this->recetaA->id])
            ->assertNotFound();

        $this->assertSame(['original'], $this->comidaAjena->items()->pluck('notes')->all());
    }

    public function test_no_cambia_la_comida_del_plan_de_otro_medico_que_no_es_de_su_equipo(): void
    {
        $this->actingAs($this->medicoA)
            ->putJson(route('nutrition.plans.meals.swap-recipe', [$this->planAjeno, $this->comidaAjena]), ['recipe_id' => $this->recetaA->id])
            ->assertNotFound();

        $this->assertSame(['original'], $this->comidaAjena->items()->pluck('notes')->all());
    }

    public function test_no_recalcula_ni_copia_a_plantilla_el_plan_de_otro_medico(): void
    {
        $this->actingAs($this->medicoA)
            ->postJson(route('nutrition.plans.recalculate', $this->planAjeno))
            ->assertNotFound();

        $this->actingAs($this->medicoA)
            ->postJson(route('nutrition.plans.save-as-template', $this->planAjeno), ['name' => 'Copia'])
            ->assertNotFound();

        $this->assertSame(0, NutritionTemplate::query()->count());
    }

    public function test_el_medico_sigue_trabajando_su_propio_plan(): void
    {
        $this->actingAs($this->medicoA)
            ->putJson(route('nutrition.plans.meals.swap-recipe', [$this->planA, $this->comidaA]), ['recipe_id' => $this->recetaA->id])
            ->assertOk();
        $this->assertSame([$this->recetaA->id], $this->comidaA->items()->pluck('recipe_id')->map(fn ($v) => (int) $v)->all());

        $this->actingAs($this->medicoA)
            ->postJson(route('nutrition.plans.recalculate', $this->planA))
            ->assertOk();
    }

    // Seguimiento 2026-11-25: lo que modifica el plan exige lo mismo que editarlo (el creador); ver y el PDF, el equipo.

    private function miembroDelEquipoDe(User $principal): User
    {
        $miembro = $this->medico('equipo-'.uniqid());
        DoctorTeamMember::create([
            'organization_id' => $this->org->id, 'principal_user_id' => $principal->id, 'member_user_id' => $miembro->id,
            'status' => 'active', 'created_by_user_id' => $principal->id,
        ]);

        return $miembro;
    }

    public function test_el_equipo_ve_el_plan_pero_no_le_cambia_comidas_ni_lo_recalcula(): void
    {
        $miembro = $this->miembroDelEquipoDe($this->medicoA);
        $recetaDelEquipo = NutritionRecipe::create([
            'organization_id' => $this->org->id, 'name' => 'Huevo', 'created_by_user_id' => $miembro->id, 'is_active' => true,
        ]);

        $this->actingAs($miembro)->getJson(route('nutrition.plans.show', $this->planA))->assertOk();

        $this->actingAs($miembro)
            ->putJson(route('nutrition.plans.meals.swap-recipe', [$this->planA, $this->comidaA]), ['recipe_id' => $recetaDelEquipo->id])
            ->assertForbidden();
        $this->assertSame(['original'], $this->comidaA->items()->pluck('notes')->all());

        $this->actingAs($miembro)->postJson(route('nutrition.plans.recalculate', $this->planA))->assertForbidden();

        // Editar ya era solo del creador: el criterio de arriba es el mismo.
        $this->actingAs($miembro)->deleteJson(route('nutrition.plans.destroy', $this->planA))->assertForbidden();
    }

    // Seguimiento 2 (2026-11-25): la pestaña de Nutrición de un paciente (NutritionTabV2) pide la lista con patient_id,
    // pero index lo ignoraba y mostraba los planes de todos los pacientes del médico y su equipo.

    public function test_la_pestana_de_un_paciente_solo_lista_los_planes_de_ese_paciente(): void
    {
        [$otroPlanDeA] = $this->plan($this->medicoA);

        $ids = fn ($r) => collect($r->json('data'))->pluck('id')->map(fn ($v) => (int) $v)->all();

        $r = $this->actingAs($this->medicoA)->getJson(route('nutrition.plans.index', ['patient_id' => $this->planA->patient_id]))->assertOk();
        $this->assertSame([$this->planA->id], $ids($r));

        // Sin patient_id (Ajustes → Dietas → Planes) sigue la lista completa del médico.
        $r = $this->actingAs($this->medicoA)->getJson(route('nutrition.plans.index'))->assertOk();
        $this->assertEqualsCanonicalizing([$this->planA->id, $otroPlanDeA->id], $ids($r));
    }

    public function test_la_lista_por_paciente_no_sirve_con_un_paciente_que_no_se_ve(): void
    {
        $this->actingAs($this->medicoA)
            ->getJson(route('nutrition.plans.index', ['patient_id' => $this->planAjeno->patient_id]))
            ->assertNotFound();

        $this->actingAs($this->medicoA)
            ->getJson(route('nutrition.plans.index', ['patient_id' => 'no-es-numero']))
            ->assertUnprocessable();
    }

    // Seguimiento 3 (2026-11-25): la lista por paciente pide lo mismo que abrir su expediente (v2.patients.show: el
    // scope global DoctorPatientScope en el route binding y la organización actual en PatientController::show), ni más
    // ni menos. Patient::visibleTo era más estrecho: deja fuera al paciente que creó el titular del equipo y que no
    // tiene fila en doctor_patient, que el miembro del equipo sí puede abrir.

    public function test_el_equipo_lista_los_planes_del_paciente_que_puede_abrir_aunque_no_haya_pivote(): void
    {
        $miembro = $this->miembroDelEquipoDe($this->medicoA);
        $paciente = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->medicoA->id]);
        $this->assertSame(0, $paciente->doctors()->count(), 'el caso es un paciente sin filas en doctor_patient');
        $plan = NutritionPlan::create([
            'organization_id' => $this->org->id, 'patient_id' => $paciente->id, 'created_by_user_id' => $this->medicoA->id,
            'title' => 'Plan ficticio', 'starts_on' => '2026-11-23', 'ends_on' => '2026-11-29',
        ]);

        // Primero la lista: abrir el expediente escribe la pivote (PatientController::attachPatientToDoctor) y taparía el caso.
        $r = $this->actingAs($miembro)->getJson(route('nutrition.plans.index', ['patient_id' => $paciente->id]));
        $r->assertOk();
        $this->assertSame([$plan->id], collect($r->json('data'))->pluck('id')->map(fn ($v) => (int) $v)->all());

        // Y el mismo miembro abre el expediente de ese paciente.
        $this->actingAs($miembro)->get(route('v2.patients.show', $paciente->id))->assertOk();
    }

    public function test_un_medico_de_dos_organizaciones_no_lista_por_un_paciente_de_la_otra_igual_que_el_expediente(): void
    {
        $otraOrg = Organization::create(['name' => 'Otra clínica', 'slug' => 'otra-'.uniqid(), 'status' => 'active']);
        $this->medicoA->organizations()->attach($otraOrg->id);
        $pacienteDeLaOtra = Patient::factory()->create(['organization_id' => $otraOrg->id, 'created_by_user_id' => $this->medicoA->id]);
        $pacienteDeLaOtra->doctors()->attach($this->medicoA->id, ['role' => 'owner', 'access_granted_at' => now()]);

        // Con la organización actual en la primera, el expediente del paciente de la otra tampoco abre: no hay diferencia
        // entre ambos criterios. Quitar la organización (Patient::query() a secas) daría 200 aquí, más que el expediente.
        $this->actingAs($this->medicoA)->get(route('v2.patients.show', $pacienteDeLaOtra->id))->assertNotFound();
        $this->actingAs($this->medicoA)
            ->getJson(route('nutrition.plans.index', ['patient_id' => $pacienteDeLaOtra->id]))
            ->assertNotFound();
    }

    public function test_el_pdf_de_un_plan_ajeno_no_se_genera_ni_se_ve(): void
    {
        Storage::fake('gcs');

        $this->actingAs($this->medicoA)->postJson(route('nutrition.plans.generate-pdf', $this->planAjeno))->assertNotFound();
        $this->actingAs($this->medicoA)->get(route('nutrition.plans.pdf', $this->planAjeno))->assertNotFound();

        $this->assertNull($this->planAjeno->fresh()->pdf_path);
        $this->assertSame([], Storage::disk('gcs')->allFiles());
    }

    public function test_el_creador_y_su_equipo_ven_el_pdf_guardado(): void
    {
        Storage::fake('gcs');
        Storage::disk('gcs')->put('nutrition-plans/plan-ficticio.pdf', '%PDF-ficticio');
        Storage::disk('gcs')->buildTemporaryUrlsUsing(fn (string $path) => 'https://archivos.example.test/'.$path);
        $this->planA->forceFill(['pdf_path' => 'nutrition-plans/plan-ficticio.pdf'])->save();
        $miembro = $this->miembroDelEquipoDe($this->medicoA);

        foreach ([$this->medicoA, $miembro] as $u) {
            $this->actingAs($u)->get(route('nutrition.plans.pdf', $this->planA))
                ->assertRedirect('https://archivos.example.test/nutrition-plans/plan-ficticio.pdf');
        }
    }
}
