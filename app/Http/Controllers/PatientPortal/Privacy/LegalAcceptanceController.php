<?php

namespace App\Http\Controllers\PatientPortal\Privacy;

use App\Domain\Privacy\Actions\AcceptLegalDocumentsAction;
use App\Domain\Privacy\DTOs\AcceptLegalDocumentsDTO;
use App\Domain\Privacy\Services\LegalDocumentRegistry;
use App\Domain\Privacy\Services\PatientPortalRollout;
use App\Domain\Privacy\Services\SimplifiedNotice;
use App\Http\Controllers\Controller;
use App\Http\Requests\Privacy\AcceptLegalDocumentsRequest;
use App\Models\LegalAcceptance;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Pantalla de (re)aceptación del aviso de privacidad y las condiciones vigentes al entrar al portal. */
class LegalAcceptanceController extends Controller
{
    public function show(Request $request, LegalDocumentRegistry $registry): Response|RedirectResponse
    {
        $pending = $registry->pendingFor($request->user(), (array) config('privacy.patient_required'));
        if ($pending->isEmpty()) {
            return redirect()->intended(route('v2.portal.index'));
        }

        return Inertia::render('V2/Legal/Accept', [
            'documents' => $pending->map(fn ($d) => [
                'id' => $d->id, 'type' => $d->type, 'title' => $d->title, 'version' => $d->version,
                'url' => $d->type === 'terms' ? route('terms.service') : route('privacy.policy'),
            ])->values(),
            'first_time' => ! LegalAcceptance::where('user_id', $request->user()->id)->exists(),
            'simplified_html' => SimplifiedNotice::htmlFor($request->user()) ?? view('legal.partials.privacy-simplified')->render(),
        ]);
    }

    public function store(AcceptLegalDocumentsRequest $request, LegalDocumentRegistry $registry, AcceptLegalDocumentsAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $action->execute($user, PatientPortalRollout::patientFor($user), $registry->pendingFor($user, (array) config('privacy.patient_required')), AcceptLegalDocumentsDTO::fromRequest($request));

        return redirect()->intended(route('v2.portal.index'));
    }
}
