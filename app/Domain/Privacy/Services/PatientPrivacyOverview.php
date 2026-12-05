<?php

namespace App\Domain\Privacy\Services;

use App\Models\ArcoRequest;
use App\Models\LegalAcceptance;
use App\Models\Patient;
use App\Models\PatientConsent;
use App\Models\PatientConsentEvent;
use App\Models\User;

/** Props de "Mi privacidad" en el portal: consentimientos, oposición a IA, ARCO, quién vio mi expediente y avisos. */
final class PatientPrivacyOverview
{
    public function __construct(
        private readonly RecordAccessTimeline $timeline,
        private readonly LegalDocumentRegistry $registry,
    ) {}

    public function for(User $user, Patient $patient): array
    {
        $consents = PatientConsent::where('patient_id', $patient->id)->get()->keyBy('purpose');
        $owner = $patient->ownerDoctors()->first(['users.id', 'users.name']);

        return [
            'patient' => ['full_name' => $patient->full_name],
            'responsible' => $owner?->name,
            'consents' => collect((array) config('privacy.consent_purposes'))->map(fn (string $label, string $purpose) => [
                'purpose' => $purpose,
                'label' => $label,
                'status' => $consents->get($purpose)?->status ?? 'pending',
                'decided_at' => $consents->get($purpose)?->decided_at?->toIso8601String(),
            ])->values()->all(),
            'ai_allowed' => PatientAiPermission::allows($patient),
            'consent_history' => PatientConsentEvent::where('patient_id', $patient->id)->orderByDesc('id')->limit(50)
                ->get(['purpose', 'status', 'previous_status', 'channel', 'created_at'])
                ->map(fn ($e) => [
                    'purpose' => config("privacy.consent_purposes.{$e->purpose}", $e->purpose),
                    'status' => $e->status,
                    'previous_status' => $e->previous_status,
                    'at' => $e->created_at?->toIso8601String(),
                ])->all(),
            'arco' => ArcoRequest::where('patient_id', $patient->id)->with('events:id,arco_request_id,event,note,created_at')
                ->orderByDesc('id')->get()
                ->map(fn (ArcoRequest $a) => self::arcoArray($a))->all(),
            'arco_rights' => ArcoRequest::RIGHTS,
            'access' => $this->timeline->forPatient($patient),
            'legal' => collect(['privacy_integral', 'privacy_simplified', 'terms'])->map(function (string $t) use ($user) {
                $doc = $this->registry->current($t);
                $accepted = LegalAcceptance::where('user_id', $user->id)->where('legal_document_id', $doc->id)->latest('id')->first();

                return [
                    'type' => $t,
                    'title' => $doc->title,
                    'version' => $doc->version,
                    'accepted_at' => $accepted?->accepted_at?->toIso8601String(),
                    'url' => match ($t) {
                        'privacy_integral' => route('privacy.policy'),
                        'privacy_simplified' => route('c26.legal.privacy-simplified'),
                        default => route('terms.service'),
                    },
                ];
            })->all(),
        ];
    }

    public static function arcoArray(ArcoRequest $a): array
    {
        return [
            'id' => $a->id,
            'folio' => $a->folio,
            'right' => $a->right,
            'right_label' => ArcoRequest::RIGHTS[$a->right] ?? $a->right,
            'description' => $a->description,
            'status' => $a->status,
            'resolution' => $a->resolution,
            'resolution_label' => $a->resolution ? (ArcoRequest::RESOLUTIONS[$a->resolution] ?? $a->resolution) : null,
            'response_text' => $a->response_text,
            'extended' => $a->extended,
            'extension_reason' => $a->extension_reason,
            'received_at' => $a->received_at?->toIso8601String(),
            'response_due_on' => $a->response_due_on?->toDateString(),
            'responded_at' => $a->responded_at?->toIso8601String(),
            'effective_due_on' => $a->effective_due_on?->toDateString(),
            'effective_at' => $a->effective_at?->toIso8601String(),
            'overdue' => $a->isOverdue(),
            'events' => $a->relationLoaded('events') ? $a->events->map(fn ($e) => [
                'event' => $e->event, 'note' => $e->note, 'at' => $e->created_at?->toIso8601String(),
            ])->all() : [],
        ];
    }
}
