<?php

namespace App\Domain\Clinical\Actions;

use App\Models\Patient;
use App\Models\QuestionnaireInstrument;
use App\Models\QuestionnaireInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Crea una invitación (magic link con caducidad) para que un cuidador conteste un
 * cuestionario sin login.
 *
 * Caducidad configurable con tope de 5 días; el cuidador puede entrar hasta 3 veces.
 */
final class CreateQuestionnaireInvitationAction
{
    public const MAX_DAYS = 5;
    public const MAX_OPENS = 3;

    public function execute(Patient $patient, string $instrumentCode, int $days, User $creator): QuestionnaireInvitation
    {
        return DB::transaction(function () use ($patient, $instrumentCode, $days, $creator) {
            $instrument = QuestionnaireInstrument::where('code', $instrumentCode)
                ->where('is_active', true)
                ->firstOrFail();

            $days = max(1, min($days, self::MAX_DAYS));

            return QuestionnaireInvitation::create([
                'token' => $this->uniqueToken(),
                'questionnaire_instrument_id' => $instrument->id,
                'patient_id' => $patient->id,
                'organization_id' => $patient->organization_id,
                'created_by_user_id' => $creator->id,
                'status' => QuestionnaireInvitation::STATUS_PENDING,
                'expires_at' => now()->addDays($days),
                'max_opens' => self::MAX_OPENS,
                'opens_count' => 0,
            ]);
        }, attempts: 3);
    }

    private function uniqueToken(): string
    {
        do {
            $token = Str::random(64);
        } while (QuestionnaireInvitation::where('token', $token)->exists());

        return $token;
    }
}
