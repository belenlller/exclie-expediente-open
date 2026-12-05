<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\Clinical\Actions\CreateDoctorResourceAction;
use App\Domain\Clinical\Actions\DeleteDoctorResourceAction;
use App\Domain\Clinical\Actions\UpdateDoctorResourceAction;
use App\Domain\Clinical\DTOs\DoctorResourceDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinical\StoreDoctorResourceRequest;
use App\Http\Requests\Clinical\UpdateDoctorResourceRequest;
use App\Models\Consultation;
use App\Models\DoctorResource;
use App\Models\Patient;
use App\Models\PatientResourceApplication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class DoctorResourceController extends Controller
{
    /**
     * Display a listing of the doctor's resources.
     */
    public function index(Request $request): Response
    {
        $user = Auth::user();
        $organization = $user->currentOrganization;

        if (! $organization) {
            return Inertia::render('Clinical/DoctorResources/Index', ['resources' => [], 'categories' => []]);
        }

        $search = trim((string) $request->query('search', ''));

        $query = DoctorResource::query()
            ->where('organization_id', $organization->id)
            ->where('is_active', true);

        if ($request->has('category') && $request->category !== 'all') {
            $query->category($request->category);
        }

        if ($search !== '') {
            $query->search($search);
        }

        if (! $user->hasAnyRole(['Super Admin', 'Administrador', 'admin'])) {
            $query->forUser($user->id);
        }

        $resources = $query->with([
            'user:id,name',
            'file:id,original_name,mime_type,path,disk,size_bytes,created_at',
        ])
            ->orderBy('category')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $resources->setCollection(
            $resources->getCollection()->map(function (DoctorResource $resource) {
                $payload = $resource->toArray();
                $payload['file'] = $resource->file ? $resource->file->toArrayForUi() : null;

                return $payload;
            })
        );

        return Inertia::render('Clinical/DoctorResources/Index', [
            'resources' => $resources,
            'categories' => DoctorResource::CATEGORIES,
            'filters' => [
                'category' => $request->query('category'),
                'search' => $search,
            ],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): Response
    {
        return Inertia::render('Clinical/DoctorResources/Create', [
            'categories' => DoctorResource::CATEGORIES,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreDoctorResourceRequest $request): RedirectResponse
    {
        $dto = DoctorResourceDTO::fromRequest($request);
        app(CreateDoctorResourceAction::class)->execute($dto, $request->file('file'));

        return redirect()->route('clinical.doctor-resources.index')
            ->with('success', 'Recurso creado exitosamente.');
    }

    /**
     * Display the specified resource.
     */
    public function show(DoctorResource $doctorResource)
    {
        $this->authorize('view', $doctorResource);

        $doctorResource->load(['user', 'file', 'applications.patient', 'applications.appliedByUser']);

        $user = Auth::user();
        $patients = $this->getAssignablePatients($user, (int) $doctorResource->organization_id);
        $consultationsByPatient = $this->getConsultationsByPatient(
            (int) $doctorResource->organization_id,
            $patients->pluck('id')->all()
        );

        $payload = $doctorResource->toArray();
        $payload['file'] = $doctorResource->file ? $doctorResource->file->toArrayForUi() : null;

        return Inertia::render('Clinical/DoctorResources/Show', [
            'resource' => $payload,
            'patients' => $patients->all(),
            'consultationsByPatient' => $consultationsByPatient,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(DoctorResource $doctorResource): Response
    {
        $this->authorize('update', $doctorResource);

        return Inertia::render('Clinical/DoctorResources/Edit', [
            'resource' => $doctorResource->load('file'),
            'categories' => DoctorResource::CATEGORIES,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateDoctorResourceRequest $request, DoctorResource $doctorResource): RedirectResponse
    {
        $dto = DoctorResourceDTO::fromRequest($request);
        app(UpdateDoctorResourceAction::class)->execute($doctorResource, $dto, $request->file('file'));

        return redirect()->route('clinical.doctor-resources.index')
            ->with('success', 'Recurso actualizado exitosamente.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(DoctorResource $doctorResource): RedirectResponse
    {
        $this->authorize('delete', $doctorResource);
        app(DeleteDoctorResourceAction::class)->execute($doctorResource);

        return redirect()->route('clinical.doctor-resources.index')
            ->with('success', 'Recurso eliminado exitosamente.');
    }

    /**
     * Apply a resource to a patient.
     */
    public function applyToPatient(Request $request, DoctorResource $doctorResource)
    {
        $this->authorize('apply', $doctorResource);

        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'consultation_id' => 'nullable|exists:consultations,id',
            'custom_notes' => 'nullable|string',
        ]);

        $user = Auth::user();

        $patient = Patient::query()
            ->where('id', $validated['patient_id'])
            ->where('organization_id', $doctorResource->organization_id)
            ->firstOrFail();

        if (! empty($validated['consultation_id'])) {
            Consultation::query()
                ->where('id', $validated['consultation_id'])
                ->where('patient_id', $patient->id)
                ->where('organization_id', $doctorResource->organization_id)
                ->firstOrFail();
        }

        PatientResourceApplication::create([
            'patient_id' => $patient->id,
            'consultation_id' => $validated['consultation_id'] ?? null,
            'doctor_resource_id' => $doctorResource->id,
            'applied_by_user_id' => $user->id,
            'custom_notes' => $validated['custom_notes'] ?? null,
            'applied_at' => now(),
        ]);

        $doctorResource->incrementUsage();

        return back()->with('success', 'Recurso aplicado al paciente exitosamente.');
    }

    /**
     * Get resources by category (API endpoint).
     */
    public function byCategory(string $category)
    {
        if (! array_key_exists($category, DoctorResource::CATEGORIES)) {
            return response()->json(['error' => 'Categoría no válida'], 400);
        }

        $user = Auth::user();
        $organization = $user->currentOrganization;

        if (! $organization) {
            return response()->json([]);
        }

        $query = DoctorResource::query()
            ->where('organization_id', $organization->id)
            ->where('category', $category)
            ->where('is_active', true);

        if (! $user->hasAnyRole(['Super Admin', 'Administrador', 'admin'])) {
            $query->forUser($user->id);
        }

        $resources = $query->orderBy('name')->get([
            'id', 'name', 'description', 'category', 'content', 'file_id', 'usage_count',
        ])->map(function (DoctorResource $r) {
            return [
                'id' => $r->id,
                'name' => $r->name,
                'description' => $r->description,
                'category' => $r->category,
                'has_file' => (bool) $r->file_id,
                'usage_count' => (int) ($r->usage_count ?? 0),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => $resources,
        ]);
    }

    private function getAssignablePatients($user, int $organizationId)
    {
        $query = Patient::query()
            ->where('organization_id', $organizationId);

        if (! $user->hasAnyRole(['Super Admin', 'Administrador', 'admin'])) {
            $query->where(function ($innerQuery) use ($user) {
                $innerQuery->where('created_by_user_id', $user->id)
                    ->orWhereHas('doctors', function ($doctorQuery) use ($user) {
                        $doctorQuery->where('users.id', $user->id);
                    });
            });
        }

        // Tope duro: en orgs grandes (215k+ pacientes) cargar todo a memoria
        // tumba la página con OOM/500 para Super Admin (bug 2026-07-13).
        // Se toman los 500 más recientes; el fix completo es autocomplete
        // asíncrono en el picker (pendiente).
        return $query
            ->orderByDesc('id')
            ->limit(500)
            ->get(['id', 'public_id', 'first_name', 'paternal_last_name', 'maternal_last_name'])
            ->sortBy([['first_name', 'asc'], ['paternal_last_name', 'asc']])
            ->values()
            ->map(function (Patient $patient) {
                return [
                    'id' => $patient->id,
                    'public_id' => $patient->public_id,
                    'full_name' => trim(
                        implode(' ', array_filter([
                            $patient->first_name,
                            $patient->paternal_last_name,
                            $patient->maternal_last_name,
                        ]))
                    ),
                ];
            })
            ->values();
    }

    private function getConsultationsByPatient(int $organizationId, array $patientIds): array
    {
        if (count($patientIds) === 0) {
            return [];
        }

        return Consultation::query()
            ->where('organization_id', $organizationId)
            ->whereIn('patient_id', $patientIds)
            ->orderByDesc('consulted_at')
            ->limit(10000) // guarda de memoria: 20 por paciente se recorta abajo
            ->get(['id', 'patient_id', 'consulted_at'])
            ->groupBy('patient_id')
            ->map(function ($consultations) {
                return $consultations->take(20)->values()->map(function (Consultation $consultation) {
                    return [
                        'id' => $consultation->id,
                        'label' => $consultation->consulted_at
                            ? $consultation->consulted_at->format('Y-m-d H:i')
                            : 'Sin fecha',
                    ];
                })->all();
            })
            ->all();
    }
}
