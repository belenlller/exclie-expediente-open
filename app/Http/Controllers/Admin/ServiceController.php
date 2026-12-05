<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MedicalService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ServiceController extends Controller
{
    /**
     * Listar servicios del usuario autenticado
     */
    public function index(Request $request)
    {
        $query = MedicalService::query()
            ->where('user_id', auth()->id())
            ->orderBy('name');

        // Filtro por tipo
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        // Búsqueda
        if ($request->filled('search')) {
            $query->search($request->search);
        }

        $services = $query->paginate(15)->withQueryString();

        return Inertia::render('Admin/Services/Index', [
            'services' => $services,
            'filters' => $request->only(['type', 'search']),
        ]);
    }

    /**
     * Crear nuevo servicio
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:service,product',
            'price' => 'required|numeric|min:0',
            'code' => 'nullable|string|max:50',
        ]);

        MedicalService::create([
            ...$validated,
            'user_id' => auth()->id(),
        ]);

        return redirect()->back()->with('success', 'Servicio creado exitosamente');
    }

    /**
     * Actualizar servicio existente
     */
    public function update(Request $request, MedicalService $service)
    {
        // Verificar propiedad
        if ($service->user_id !== auth()->id()) {
            abort(403, 'No tienes permiso para editar este servicio');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:service,product',
            'price' => 'required|numeric|min:0',
            'code' => 'nullable|string|max:50',
        ]);

        $service->update($validated);

        return redirect()->back()->with('success', 'Servicio actualizado exitosamente');
    }

    /**
     * Eliminar servicio
     */
    public function destroy(MedicalService $service)
    {
        // Verificar propiedad
        if ($service->user_id !== auth()->id()) {
            abort(403, 'No tienes permiso para eliminar este servicio');
        }

        $service->delete();

        return redirect()->back()->with('success', 'Servicio eliminado exitosamente');
    }

    /**
     * Búsqueda para autocomplete
     */
    public function search(Request $request)
    {
        $term = $request->input('q', '');

        $services = MedicalService::query()
            ->where('user_id', auth()->id())
            ->search($term)
            ->limit(10)
            ->get(['id', 'name', 'type', 'price', 'code']);

        return response()->json($services);
    }
}
