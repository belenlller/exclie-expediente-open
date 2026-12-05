<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MedicalClient;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $isSuperAdmin = $user->hasRole('Super Admin');

        // Super Admin: ve todos los clientes con sus equipos
        if ($isSuperAdmin) {
            $allClients = MedicalClient::with([
                'user:id,name,email',
                'offices' => fn ($q) => $q->where('is_active', true)->orderByDesc('is_primary'),
                'staff' => fn ($q) => $q->where('is_active', true)->with('user:id,name,email', 'office:id,name'),
            ])->orderBy('display_name')->get();

            return Inertia::render('Team/Index', [
                'client' => null,
                'allClients' => $allClients,
                'isSuperAdmin' => true,
            ]);
        }

        // Médico: ve solo su propio equipo
        $client = $user->medicalClient?->load([
            'offices' => fn ($q) => $q->where('is_active', true)->orderByDesc('is_primary'),
            'staff' => fn ($q) => $q->where('is_active', true)->with('user:id,name,email', 'office:id,name'),
        ]);

        return Inertia::render('Team/Index', [
            'client' => $client,
            'allClients' => null,
            'isSuperAdmin' => false,
        ]);
    }
}
