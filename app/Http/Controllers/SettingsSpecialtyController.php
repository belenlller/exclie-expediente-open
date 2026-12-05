<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateUserSpecialtiesRequest;
use App\Domain\Clinical\Services\Specialty\SpecialtyResolver;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SettingsSpecialtyController extends Controller
{
    public function __construct(
        private readonly SpecialtyResolver $resolver,
    ) {}

    /**
     * GET /settings/specialties
     * Return the catalog + user's active specialties.
     */
    public function index(): Response
    {
        $user = auth()->user();

        return Inertia::render('Settings/Specialties', [
            'catalog' => $this->resolver->catalog(),
            'activeSpecialties' => $user->activeSpecialties(),
            'defaultSpecialtyCode' => $user->default_specialty_code,
        ]);
    }

    /**
     * PUT /settings/specialties
     * Update user's active specialties and default.
     */
    public function update(UpdateUserSpecialtiesRequest $request): RedirectResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        $user->update([
            'active_specialties' => $request->validated('active_specialties'),
            'default_specialty_code' => $request->validated('default_specialty_code'),
        ]);

        return back()->with('success', 'Especialidades actualizadas.');
    }
}
