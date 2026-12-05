<?php

namespace App\Http\Controllers\Public;

use App\Domain\Clinical\Actions\RecordInvitationOpenAction;
use App\Domain\Clinical\Actions\SaveInvitationDraftAction;
use App\Domain\Clinical\Actions\SubmitInvitationAction;
use App\Domain\Clinical\DTOs\QuestionnaireResponseDTO;
use App\Domain\Clinical\Services\QuestionnaireInstrumentPresenter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\QuestionnaireDraftRequest;
use App\Http\Requests\Public\QuestionnaireSubmitRequest;
use App\Models\QuestionnaireInvitation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Llenado público de un cuestionario clínico vía magic link (SIN login).
 *
 * Captura-y-firma: aquí solo se capturan respuestas (borrador). El registro clínico
 * firmado nace cuando el médico revisa e importa. Frontera de licencia: sin puntajes,
 * sin recomendaciones.
 */
class PublicQuestionnaireController extends Controller
{
    public function show(Request $request, string $token, RecordInvitationOpenAction $recordOpen, QuestionnaireInstrumentPresenter $presenter)
    {
        $invitation = QuestionnaireInvitation::where('token', $token)->firstOrFail();

        $result = $recordOpen->execute($invitation, $request->session()->getId(), $request->ip());

        if ($result !== 'ok') {
            return Inertia::render('Public/QuestionnaireThanks', [
                'variant' => $result === 'submitted' ? 'submitted' : 'closed',
                'reason' => $result, // submitted | revoked | expired | exhausted
            ]);
        }

        $instrument = $presenter->findByCode($invitation->instrument->code);
        abort_if($instrument === null, 404);

        $patient = $invitation->patient;

        return Inertia::render('Public/QuestionnaireFill', [
            'token' => $invitation->token,
            'instrument' => $presenter->present($instrument),
            'remainingOpens' => $invitation->remainingOpens(),
            'subjectAgeYears' => $invitation->subject_age_years !== null ? (float) $invitation->subject_age_years : null,
            'patientFirstName' => $patient?->first_name, // solo nombre de pila, no PHI completo
            'draft' => [
                'responses' => $invitation->responses ?? [],
                'start_items' => $invitation->start_items ?? [],
                'informant_name' => $invitation->informant_name,
                'informant_relationship' => $invitation->informant_relationship,
                'subject_age_years' => $invitation->subject_age_years !== null ? (float) $invitation->subject_age_years : null,
            ],
        ]);
    }

    public function draft(QuestionnaireDraftRequest $request, string $token, SaveInvitationDraftAction $action): JsonResponse
    {
        $invitation = QuestionnaireInvitation::where('token', $token)->firstOrFail();
        abort_unless($invitation->canAcceptResponses(), 410);

        $action->execute($invitation, QuestionnaireResponseDTO::fromRequest($request));

        return response()->json(['ok' => true, 'saved_at' => now()->toIso8601String()]);
    }

    public function submit(QuestionnaireSubmitRequest $request, string $token, SubmitInvitationAction $action)
    {
        $invitation = QuestionnaireInvitation::where('token', $token)->firstOrFail();
        abort_unless($invitation->canAcceptResponses(), 410);

        $action->execute($invitation, QuestionnaireResponseDTO::fromRequest($request), $request->ip());

        return redirect()->route('public.questionnaire.show', ['token' => $token]);
    }
}
