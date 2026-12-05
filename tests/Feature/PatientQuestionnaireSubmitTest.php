<?php

namespace Tests\Feature;

use App\Domain\Clinical\Actions\CreateQuestionnaireInvitationAction;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\QuestionnaireInstrument;
use App\Models\QuestionnaireInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Regresión (auditoría 2026-10-02): el envío de un tamizaje desde la app
 * móvil daba 500 "Field 'expires_at' doesn't have a default value".
 */
class PatientQuestionnaireSubmitTest extends TestCase
{
    use RefreshDatabase;

    public function test_paciente_envia_tamizaje_y_se_guarda_con_caducidad(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::query()->firstOrCreate(['name' => 'Paciente', 'guard_name' => 'web']);

        $org = Organization::create(['name' => 'O', 'slug' => 'o-quest', 'status' => 'active']);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('Paciente');
        $patient = Patient::factory()->create(['organization_id' => $org->id, 'user_id' => $user->id]);

        $inst = QuestionnaireInstrument::create([
            'code' => 'phq9_es', 'name' => 'PHQ-9', 'short_name' => 'PHQ-9', 'is_active' => true,
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/patient/cuestionarios/phq9_es', [
            'responses' => ['phq9' => ['1' => 1, '2' => 0]],
        ])->assertOk()->assertJson(['ok' => true]);

        $inv = QuestionnaireInvitation::where('patient_id', $patient->id)->firstOrFail();
        $this->assertSame('submitted', $inv->status);
        $this->assertSame($inst->id, $inv->questionnaire_instrument_id);
        $this->assertNotNull($inv->expires_at);
        $this->assertTrue($inv->expires_at->isFuture());
        $this->assertTrue($inv->expires_at->lte(now()->addDays(CreateQuestionnaireInvitationAction::MAX_DAYS)->addMinute()));
    }
}
