<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Actions\FlattenConsultationForSinbaAction;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M-005 (GIIS-B015 var 1): la CLUES se guarda en `organizations.clues` y llega al
 * expediente SINBA sin pasar por --clues.
 */
class OrganizationCluesTest extends TestCase
{
    use RefreshDatabase;

    public function test_clues_is_persisted_on_organization(): void
    {
        $org = Organization::create(['name' => 'Clínica CLUES', 'slug' => 'clinica-clues', 'clues' => 'CHSSA001234']);

        $this->assertSame('CHSSA001234', $org->fresh()->clues);
    }

    public function test_flatten_reads_clues_from_persisted_organization(): void
    {
        $org = Organization::create(['name' => 'Clínica CLUES', 'slug' => 'clinica-clues-2', 'clues' => 'CHSSA001234']);

        $expediente = (new FlattenConsultationForSinbaAction())->execute(
            (object) ['organization' => $org->fresh()]
        );

        $this->assertSame('CHSSA001234', $expediente['establecimiento']['clues']);
    }

    public function test_organization_without_clues_stays_null(): void
    {
        $org = Organization::create(['name' => 'Sin CLUES', 'slug' => 'sin-clues']);

        $this->assertNull($org->fresh()->clues);
    }
    /**
     * Médico miembro de la organización (como queda tras el alta: pivote 'member', CreateDoctorOrganizationAction).
     * Desde la revisión de seguridad 2026-11-23 los datos de la organización ya no los edita cualquier usuario con
     * current_organization_id: hace falta ser personal clínico miembro o administrarla.
     */
    private function userWithOrg(): array
    {
        $org = Organization::create(['name' => 'Clínica Ajustes', 'slug' => 'clinica-ajustes-'.uniqid()]);
        $user = User::factory()->create(['current_organization_id' => $org->id]);
        $user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('Médico', 'web'));
        $user->organizations()->attach($org->id, ['role' => 'member']);

        return [$user, $org];
    }

    public function test_settings_rejects_clues_from_users_who_are_not_clinical_members(): void
    {
        [, $org] = $this->userWithOrg();
        // El paciente iría primero a aceptar el aviso de privacidad; aquí interesa la autorización del controlador.
        $this->withoutMiddleware(\App\Http\Middleware\EnsureLegalDocumentsAccepted::class);

        // Solo current_organization_id, sin ser miembro ni tener rol (el usuario que antes usaba esta prueba).
        $ajeno = User::factory()->create(['current_organization_id' => $org->id]);
        $this->actingAs($ajeno)->post('/settings/organization', ['clues' => 'CHSSA001234'])->assertForbidden();

        // Paciente miembro de la organización.
        $paciente = User::factory()->create(['current_organization_id' => $org->id]);
        $paciente->assignRole(\Spatie\Permission\Models\Role::findOrCreate('Paciente', 'web'));
        $paciente->organizations()->attach($org->id, ['role' => 'member']);
        $this->actingAs($paciente)->post('/settings/organization', ['clues' => 'CHSSA001234'])->assertForbidden();

        $this->assertNull($org->fresh()->clues);
    }

    public function test_settings_captures_clues_normalized_to_uppercase(): void
    {
        [$user, $org] = $this->userWithOrg();

        $this->actingAs($user)
            ->post('/settings/organization', ['clues' => ' chssa001234 '])
            ->assertSessionHasNoErrors();

        $this->assertSame('CHSSA001234', $org->fresh()->clues);
    }

    public function test_settings_rejects_malformed_clues(): void
    {
        [$user, $org] = $this->userWithOrg();

        foreach (['CHSSA00123', 'CHSSA0012345', 'CH1SA001234', 'CHSSA00123X'] as $bad) {
            $this->actingAs($user)
                ->post('/settings/organization', ['clues' => $bad])
                ->assertSessionHasErrors('clues');
        }

        $this->assertNull($org->fresh()->clues);
    }

    public function test_settings_update_without_clues_keeps_existing_value(): void
    {
        [$user, $org] = $this->userWithOrg();
        $org->forceFill(['clues' => 'CHSSA001234'])->save();

        $this->actingAs($user)
            ->post('/settings/organization', ['business_name' => 'Otra razón social'])
            ->assertSessionHasNoErrors();

        $this->assertSame('CHSSA001234', $org->fresh()->clues);
    }
}
