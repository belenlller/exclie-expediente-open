<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Http\Requests\Clinical\PatientAntecedentStoreRequest;
use App\Http\Requests\Clinical\PatientAntecedentUpdateRequest;
use App\Models\Patient;
use App\Models\PatientAntecedent;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PatientAntecedentController extends ClinicalBaseController
{
    public function index(Patient $patient): Response
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $patient->organization_id === $orgId, 404);
        PatientAccessLogger::log($patient, 'view_antecedents', request());

        $antecedents = PatientAntecedent::query()
            ->where('organization_id', $orgId)
            ->where('patient_id', $patient->id)
            ->orderByDesc('id')
            ->get([
                'id',
                'organization_id',
                'patient_id',
                'antecedent_type',
                'description',
                'is_denied',
                'since_date',
                'since_text',
                'fur',
                'menarca',
                'gestas',
                'partos',
                'cesareas',
                'abortos',
                'ivsa',
                'mpf',
                'ciclos_regulares',
                'duracion_ciclo',
                'dias_sangrado',
                'ritmo',
                'dismenorrea',
                'lui',
                'embarazos_ectopicos',
                'fup',
                'fuc',
                'causa_cesarea',
                'fua',
                'lactancia',
                'tiempo_lactancia',
                'pap_fecha',
                'pap_resultado',
                'mamografia_fecha',
                'mamografia_resultado',
                'notas_ginecologicas',
                'created_at',
            ]);

        return Inertia::render('Clinical/Patients/Antecedents/Index', [
            'patient' => $patient->only(['id', 'public_id', 'first_name', 'paternal_last_name', 'maternal_last_name', 'sex']),
            'antecedents' => $antecedents,
        ]);
    }

    public function store(PatientAntecedentStoreRequest $request, Patient $patient): RedirectResponse
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $patient->organization_id === $orgId, 404);

        $validated = $request->validated();

        // Prevenir duplicados de forma atomica: firstOrCreate usa INSERT ... ON DUPLICATE
        // internamente, eliminando la race condition entre exists() y create().
        $isDenied = !empty($validated['is_denied']);

        $antecedent = PatientAntecedent::firstOrCreate(
            [
                'organization_id' => $orgId,
                'patient_id' => $patient->id,
                'description' => $validated['description'],
                'is_denied' => $isDenied,
            ],
            [
                'created_by_user_id' => auth()->id(),
                ...$validated,
            ]
        );
        if ($antecedent->wasRecentlyCreated) {
            ClinicalAuditLogger::log('antecedent.created', $antecedent, $request, ['paciente_id' => (int) $patient->id]);
        }

        // back() preserva el origen: si viene de la consulta, regresa a la consulta;
        // si viene de la página de antecedentes, regresa a la misma página.
        return redirect()->back();
    }

    public function update(
        PatientAntecedentUpdateRequest $request,
        Patient $patient,
        PatientAntecedent $antecedent
    ): RedirectResponse {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $patient->organization_id === $orgId, 404);
        abort_unless(
            (int) $antecedent->organization_id === $orgId
                && (int) $antecedent->patient_id === (int) $patient->id,
            404
        );

        $antecedent->update($request->validated());
        ClinicalAuditLogger::log('antecedent.updated', $antecedent, $request, [
            'paciente_id' => (int) $patient->id,
            'campos' => array_values(array_diff(array_keys($antecedent->getChanges()), ['updated_at'])),
        ]);

        return redirect()->back();
    }

    public function destroy(Patient $patient, PatientAntecedent $antecedent): RedirectResponse
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $patient->organization_id === $orgId, 404);
        abort_unless(
            (int) $antecedent->organization_id === $orgId
                && (int) $antecedent->patient_id === (int) $patient->id,
            404
        );

        $antecedent->delete();
        ClinicalAuditLogger::log('antecedent.deleted', $antecedent, request(), ['paciente_id' => (int) $patient->id]);

        return redirect()->back();
    }
}
