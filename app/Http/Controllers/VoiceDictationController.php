<?php

namespace App\Http\Controllers;

use App\Models\Consultation;
use App\Models\VoiceDictationSession;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class VoiceDictationController extends Controller
{
    public function start(Request $request, Consultation $consultation): Response
    {
        $this->authorize('update', $consultation);

        $session = VoiceDictationSession::create([
            'session_uuid' => (string) Str::uuid(),
            'consultation_id' => $consultation->id,
            'patient_id' => $consultation->patient_id,
            'doctor_user_id' => $request->user()->id,
            'audio_gcs_uri' => '',
            'transcription_raw' => '',
            'ai_provider' => 'pending',
            'ai_model' => 'pending',
            'status' => 'pending',
        ]);

        $consultation->load([
            'patient' => function ($q) {
                $q->with(['allergies', 'antecedents']);
            },
        ]);

        $patient = $consultation->patient;

        $recentConsultations = Consultation::query()
            ->where('patient_id', $patient->id)
            ->where('id', '!=', $consultation->id)
            ->orderByDesc('consulted_at')
            ->limit(3)
            ->get(['id', 'consulted_at', 'reason', 'assessment', 'specialty_code']);

        $doctor = $request->user();
        $doctorSpecialty = $doctor->specialty
            ?? optional($doctor->doctor)->specialty
            ?? 'general';

        return Inertia::render('V2/VoiceDictation/Session', [
            'session' => $session,
            'consultation' => [
                'id' => $consultation->id,
                'reason' => $consultation->reason,
                'consulted_at' => $consultation->consulted_at,
                'visit_kind' => $consultation->visit_kind,
                'specialty_code' => $consultation->specialty_code,
                'has_existing_soap' => filled($consultation->subjective)
                    || filled($consultation->objective)
                    || filled($consultation->assessment)
                    || filled($consultation->plan),
                'patient' => [
                    'id' => $patient->id,
                    'full_name' => $patient->full_name,
                    'age' => $patient->age,
                    'sex' => $patient->sex,
                    'blood_type' => $patient->blood_type,
                    'allergies' => $patient->allergies->map(fn ($a) => [
                        'id' => $a->id,
                        'substance' => $a->allergen,
                        'reaction' => $a->reaction_description,
                        'severity' => $a->severity,
                    ])->values(),
                    'antecedents' => $patient->antecedents
                        ->where('is_denied', false)
                        ->map(fn ($a) => [
                            'id' => $a->id,
                            'type' => $a->antecedent_type,
                            'description' => $a->description,
                        ])->values(),
                ],
            ],
            'recentConsultations' => $recentConsultations->map(fn ($c) => [
                'id' => $c->id,
                'consulted_at' => $c->consulted_at,
                'reason' => $c->reason,
                'assessment' => Str::limit((string) $c->assessment, 140),
                'specialty_code' => $c->specialty_code,
            ]),
            'doctor' => [
                'specialty' => $doctorSpecialty,
            ],
            'microserviceUrl' => config('services.exclie_voice.url'),
        ]);
    }

    public function show(VoiceDictationSession $session): Response
    {
        $this->authorize('view', $session->consultation);

        return Inertia::render('V2/VoiceDictation/Review', [
            'session' => $session->load('generatedDocuments'),
        ]);
    }
}
