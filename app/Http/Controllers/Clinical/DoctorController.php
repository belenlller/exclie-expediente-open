<?php

namespace App\Http\Controllers\Clinical;

use App\Http\Requests\Clinical\DoctorStoreRequest;
use App\Http\Requests\Clinical\DoctorUpdateRequest;
use App\Models\Doctor;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class DoctorController extends ClinicalBaseController
{
    public function index(): Response
    {
        $orgId = $this->currentOrganizationId();

        $doctors = Doctor::query()
            ->where('organization_id', $orgId)
            ->orderByDesc('id')
            ->get([
                'id',
                'organization_id',
                'user_id',
                'first_name',
                'paternal_last_name',
                'maternal_last_name',
                'professional_license',
                'specialty',
                'phone',
                'email',
                'created_at',
            ]);

        return Inertia::render('Clinical/Doctors/Index', [
            'doctors' => $doctors,
        ]);
    }

    public function store(DoctorStoreRequest $request): RedirectResponse
    {
        $orgId = $this->currentOrganizationId();

        Doctor::create([
            'organization_id' => $orgId,
            ...$request->validated(),
        ]);

        return redirect()->back();
    }

    public function update(DoctorUpdateRequest $request, Doctor $doctor): RedirectResponse
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $doctor->organization_id === $orgId, 404);

        $doctor->update($request->validated());

        return redirect()->back();
    }

    public function destroy(Doctor $doctor): RedirectResponse
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $doctor->organization_id === $orgId, 404);

        $doctor->delete();

        return redirect()->back();
    }
}
