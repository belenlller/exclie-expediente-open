<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\Clinical\Actions\CreateQuestionnaireInvitationAction;
use App\Domain\Clinical\Actions\RegenerateQuestionnaireInvitationAction;
use App\Domain\Clinical\Actions\RevokeQuestionnaireInvitationAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinical\StoreQuestionnaireInvitationRequest;
use App\Models\Patient;
use App\Models\QuestionnaireInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Gestión por el médico de los enlaces de cuestionario (magic link con caducidad).
 * Controllers delgados: validan, autorizan ownership y delegan en Actions.
 */
class QuestionnaireInvitationController extends Controller
{
    public function store(StoreQuestionnaireInvitationRequest $request, Patient $patient, CreateQuestionnaireInvitationAction $action): RedirectResponse
    {
        $this->assertPatientInOrg($patient);

        $invitation = $action->execute(
            $patient,
            $request->validated('instrument_code'),
            (int) $request->validated('days'),
            $request->user(),
        );

        return back()->with('success', 'Enlace de cuestionario generado.')
            ->with('questionnaire_link', route('public.questionnaire.show', ['token' => $invitation->token]));
    }

    public function revoke(Patient $patient, QuestionnaireInvitation $invitation, RevokeQuestionnaireInvitationAction $action): RedirectResponse
    {
        $this->assertOwnership($patient, $invitation);
        $action->execute($invitation);

        return back()->with('success', 'Enlace cancelado.');
    }

    public function regenerate(Request $request, Patient $patient, QuestionnaireInvitation $invitation, RegenerateQuestionnaireInvitationAction $action): RedirectResponse
    {
        $this->assertOwnership($patient, $invitation);
        $days = (int) $request->integer('days', 5);
        $days = max(1, min($days, CreateQuestionnaireInvitationAction::MAX_DAYS));

        $new = $action->execute($invitation, $days, $request->user());

        return back()->with('success', 'Enlace regenerado.')
            ->with('questionnaire_link', route('public.questionnaire.show', ['token' => $new->token]));
    }

    private function assertPatientInOrg(Patient $patient): void
    {
        abort_unless((int) $patient->organization_id === (int) auth()->user()->current_organization_id, 404);
    }

    private function assertOwnership(Patient $patient, QuestionnaireInvitation $invitation): void
    {
        $this->assertPatientInOrg($patient);
        abort_unless((int) $invitation->patient_id === (int) $patient->id, 404);
    }
}
