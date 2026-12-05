<?php

namespace Tests\Feature\Clinical;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PsychologyNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Notas de psicología (rutas v2/psychology). Datos ficticios.
 *
 * Defecto del 2026-11-29: PUT y DELETE /v2/psychology/{patient}/notes/{note} daban 500 porque el controlador recibía el
 * id del paciente donde esperaba la nota (TypeError), y crear una nota con «Objetivo» vacío daba 500 porque la columna
 * objective es NOT NULL. Los permisos «view/create psychology_notes» no los siembra ningún seeder: se crean aquí para
 * llegar al código.
 */
class NotasPsicologiaTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $psicologa;

    private User $otroColega;

    private Patient $paciente;

    private Patient $otroPaciente;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        foreach (['view psychology_notes', 'create psychology_notes'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        Role::findOrCreate('Médico', 'web')->givePermissionTo(['view psychology_notes', 'create psychology_notes']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->org = Organization::create(['name' => 'Org Psico', 'slug' => 'org-psico-'.uniqid(), 'status' => 'active']);
        $this->psicologa = $this->usuario('psicologa');
        $this->otroColega = $this->usuario('colega');

        $this->paciente = $this->pacienteDe($this->psicologa);
        $this->otroPaciente = $this->pacienteDe($this->psicologa);
        $this->paciente->doctors()->attach($this->otroColega->id, ['role' => 'guest', 'access_granted_at' => now()]);
    }

    public function test_crear_una_nota_con_objetivo_vacio_la_guarda(): void
    {
        $this->actingAs($this->psicologa)
            ->post(route('v2.psychology.notes.store', $this->paciente), [
                'consultation_date' => '2026-11-20 10:00:00',
                'subjective' => 'S-FICTICIO', 'objective' => '', 'assessment' => 'A-FICTICIO', 'plan' => 'P-FICTICIO',
            ])
            ->assertRedirect(route('v2.psychology.notes.index', $this->paciente));

        $nota = PsychologyNote::query()->sole();
        $this->assertSame('', $nota->objective);
        $this->assertSame((int) $this->psicologa->id, (int) $nota->user_id);
    }

    public function test_crear_una_nota_sin_el_campo_objetivo_la_guarda(): void
    {
        $this->actingAs($this->psicologa)
            ->post(route('v2.psychology.notes.store', $this->paciente), [
                'consultation_date' => '2026-11-20 10:00:00',
                'subjective' => 'S-FICTICIO', 'assessment' => 'A-FICTICIO', 'plan' => 'P-FICTICIO',
            ])
            ->assertRedirect(route('v2.psychology.notes.index', $this->paciente));

        $this->assertSame('', PsychologyNote::query()->sole()->objective);
    }

    public function test_la_autora_edita_su_nota_en_borrador(): void
    {
        $nota = $this->nota($this->paciente);

        $this->actingAs($this->psicologa)
            ->put(route('v2.psychology.notes.update', [$this->paciente, $nota]), $this->campos(['plan' => 'PLAN-CORREGIDO', 'objective' => '']))
            ->assertRedirect(route('v2.psychology.notes.index', $this->paciente));

        $fresca = $nota->fresh();
        $this->assertSame('PLAN-CORREGIDO', $fresca->plan);
        $this->assertSame('', $fresca->objective);
        $this->assertSame('draft', $fresca->status);
    }

    public function test_editar_sin_mandar_objetivo_lo_conserva(): void
    {
        $nota = $this->nota($this->paciente);
        $campos = $this->campos(['plan' => 'PLAN-CORREGIDO']);
        unset($campos['objective']);

        $this->actingAs($this->psicologa)
            ->put(route('v2.psychology.notes.update', [$this->paciente, $nota]), $campos)
            ->assertRedirect(route('v2.psychology.notes.index', $this->paciente));

        $this->assertSame('O-ORIGINAL', $nota->fresh()->objective);
        $this->assertSame('PLAN-CORREGIDO', $nota->fresh()->plan);
    }

    public function test_la_autora_finaliza_su_nota(): void
    {
        $nota = $this->nota($this->paciente);

        $this->actingAs($this->psicologa)
            ->put(route('v2.psychology.notes.update', [$this->paciente, $nota]), $this->campos(['finalize' => true]))
            ->assertRedirect();

        $this->assertSame('finalized', $nota->fresh()->status);
        $this->assertNotNull($nota->fresh()->finalized_at);
    }

    public function test_la_autora_borra_su_nota_en_borrador_y_queda_en_papelera(): void
    {
        $nota = $this->nota($this->paciente);

        $this->actingAs($this->psicologa)
            ->from(route('v2.psychology.notes.index', $this->paciente))
            ->delete(route('v2.psychology.notes.destroy', [$this->paciente, $nota]))
            ->assertRedirect(route('v2.psychology.notes.index', $this->paciente));

        $this->assertSoftDeleted('psychology_notes', ['id' => $nota->id]);
    }

    public function test_otro_colega_no_edita_ni_borra_la_nota_ajena(): void
    {
        $nota = $this->nota($this->paciente);

        $this->actingAs($this->otroColega)
            ->put(route('v2.psychology.notes.update', [$this->paciente, $nota]), $this->campos(['plan' => 'PLAN-AJENO']))
            ->assertForbidden();
        $this->actingAs($this->otroColega)
            ->delete(route('v2.psychology.notes.destroy', [$this->paciente, $nota]))
            ->assertForbidden();

        $this->assertSame('P-ORIGINAL', $nota->fresh()->plan);
        $this->assertNotSoftDeleted('psychology_notes', ['id' => $nota->id]);
    }

    public function test_la_nota_no_se_toca_por_la_url_de_otro_paciente(): void
    {
        $nota = $this->nota($this->paciente);

        $this->actingAs($this->psicologa)
            ->put(route('v2.psychology.notes.update', [$this->otroPaciente, $nota]), $this->campos(['plan' => 'PLAN-CRUZADO']))
            ->assertNotFound();
        $this->actingAs($this->psicologa)
            ->delete(route('v2.psychology.notes.destroy', [$this->otroPaciente, $nota]))
            ->assertNotFound();

        $this->assertSame('P-ORIGINAL', $nota->fresh()->plan);
        $this->assertNotSoftDeleted('psychology_notes', ['id' => $nota->id]);
    }

    public function test_una_nota_finalizada_no_se_borra(): void
    {
        $nota = $this->nota($this->paciente, ['status' => 'finalized', 'finalized_at' => now()]);

        $this->actingAs($this->psicologa)
            ->delete(route('v2.psychology.notes.destroy', [$this->paciente, $nota]))
            ->assertForbidden();

        $this->assertNotSoftDeleted('psychology_notes', ['id' => $nota->id]);
    }

    // ── Ayudantes ───────────────────────────────────────────────────────────

    private function usuario(string $alias): User
    {
        $u = User::factory()->create([
            'email' => "{$alias}-".uniqid().'@example.test', 'is_onboarding_complete' => true, 'is_active' => true,
            'current_organization_id' => $this->org->id,
        ]);
        $u->assignRole('Médico');
        $u->organizations()->attach($this->org->id);

        return $u;
    }

    private function pacienteDe(User $titular): Patient
    {
        $p = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $titular->id]);
        $p->doctors()->attach($titular->id, ['role' => 'owner', 'access_granted_at' => now()]);

        return $p;
    }

    private function nota(Patient $paciente, array $attrs = []): PsychologyNote
    {
        $nota = new PsychologyNote($attrs + [
            'consultation_date' => '2026-11-20 10:00:00',
            'subjective' => 'S-ORIGINAL', 'objective' => 'O-ORIGINAL', 'assessment' => 'A-ORIGINAL', 'plan' => 'P-ORIGINAL',
        ]);
        $nota->patient_id = $paciente->id;
        $nota->user_id = $this->psicologa->id;
        $nota->status = $attrs['status'] ?? 'draft';
        $nota->save();

        return $nota;
    }

    private function campos(array $cambios = []): array
    {
        return $cambios + [
            'consultation_date' => '2026-11-20 10:00:00',
            'subjective' => 'S-ORIGINAL', 'objective' => 'O-ORIGINAL', 'assessment' => 'A-ORIGINAL', 'plan' => 'P-ORIGINAL',
        ];
    }
}
