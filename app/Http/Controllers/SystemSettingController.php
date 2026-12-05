<?php

namespace App\Http\Controllers;

use App\Http\Requests\SystemSetting\BulkUpdateSystemSettingRequest;
use App\Http\Requests\SystemSetting\StoreSystemSettingRequest;
use App\Http\Requests\SystemSetting\UpdateSystemSettingRequest;
use App\Models\SystemSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingController extends Controller
{
    public function index(Request $request): Response
    {
        $query = SystemSetting::query();

        if ($request->has('category') && $request->category) {
            $query->byCategory($request->category);
        }

        if ($request->has('is_system')) {
            $request->boolean('is_system')
                ? $query->system()
                : $query->user();
        }

        if ($request->has('is_encrypted')) {
            $request->boolean('is_encrypted')
                ? $query->encrypted()
                : $query->where('is_encrypted', false);
        }

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('key', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $settings = $query->orderBy('category')
            ->orderBy('key')
            ->paginate(50)
            ->through(function ($setting) {
                return [
                    'id' => $setting->id,
                    'key' => $setting->key,
                    'value' => $setting->is_encrypted ? '***ENCRYPTED***' : $setting->getProcessedValue(),
                    'raw_value' => $setting->is_encrypted ? null : $setting->value,
                    'type' => $setting->type,
                    'category' => $setting->category,
                    'description' => $setting->description,
                    'is_encrypted' => $setting->is_encrypted,
                    'is_system' => $setting->is_system,
                    'created_at' => $setting->created_at,
                    'updated_at' => $setting->updated_at,
                ];
            });

        return Inertia::render('SystemSettings/Index', [
            'settings' => $settings,
            'filters' => $request->only(['category', 'is_system', 'is_encrypted', 'search']),
        ]);
    }

    public function show(string $key): JsonResponse
    {
        $setting = SystemSetting::where('key', $key)->first();
        abort_unless($setting, 404, 'Configuración no encontrada.');

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $setting->id,
                'key' => $setting->key,
                'value' => $setting->is_encrypted ? '***ENCRYPTED***' : $setting->getProcessedValue(),
                'type' => $setting->type,
                'category' => $setting->category,
                'description' => $setting->description,
                'is_encrypted' => $setting->is_encrypted,
                'is_system' => $setting->is_system,
                'created_at' => $setting->created_at,
                'updated_at' => $setting->updated_at,
            ],
        ]);
    }

    public function store(StoreSystemSettingRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $setting = SystemSetting::setValue(
            $validated['key'],
            $validated['value'],
            $validated['type'],
            [
                'description' => $validated['description'] ?? null,
                'is_encrypted' => $validated['is_encrypted'] ?? false,
                'is_system' => $validated['is_system'] ?? false,
                'category' => $validated['category'] ?? 'general',
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Configuración creada exitosamente.',
            'data' => [
                'id' => $setting->id,
                'key' => $setting->key,
                'type' => $setting->type,
                'category' => $setting->category,
                'description' => $setting->description,
                'is_encrypted' => $setting->is_encrypted,
                'is_system' => $setting->is_system,
            ],
        ], 201);
    }

    public function update(UpdateSystemSettingRequest $request, string $key): JsonResponse
    {
        $setting = SystemSetting::where('key', $key)->first();
        abort_unless($setting, 404, 'Configuración no encontrada.');

        if ($setting->is_system && ! $request->user()->isAdmin()) {
            abort(403, 'No tiene permiso para modificar configuraciones del sistema.');
        }

        $validated = $request->validated();

        $updatedSetting = SystemSetting::setValue(
            $key,
            $validated['value'],
            $validated['type'] ?? $setting->type,
            [
                'description' => $validated['description'] ?? $setting->description,
                'is_encrypted' => $validated['is_encrypted'] ?? $setting->is_encrypted,
                'is_system' => $validated['is_system'] ?? $setting->is_system,
                'category' => $validated['category'] ?? $setting->category,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Configuración actualizada exitosamente.',
            'data' => [
                'id' => $updatedSetting->id,
                'key' => $updatedSetting->key,
                'type' => $updatedSetting->type,
                'category' => $updatedSetting->category,
                'description' => $updatedSetting->description,
                'is_encrypted' => $updatedSetting->is_encrypted,
                'is_system' => $updatedSetting->is_system,
            ],
        ]);
    }

    public function destroy(string $key): JsonResponse
    {
        $setting = SystemSetting::where('key', $key)->first();
        abort_unless($setting, 404, 'Configuración no encontrada.');
        abort_if($setting->is_system, 403, 'No se pueden eliminar configuraciones del sistema.');

        SystemSetting::deleteByKey($key);

        return response()->json(['success' => true, 'message' => 'Configuración eliminada exitosamente.']);
    }

    public function bulkUpdate(BulkUpdateSystemSettingRequest $request): JsonResponse
    {
        $settings = $request->input('settings');
        $updated = [];
        $errors = [];

        foreach ($settings as $settingData) {
            try {
                $existingSetting = SystemSetting::where('key', $settingData['key'])->first();

                if ($existingSetting && $existingSetting->is_system && ! $request->user()->isAdmin()) {
                    $errors[] = ['key' => $settingData['key'], 'error' => 'No tiene permiso para modificar esta configuración del sistema.'];

                    continue;
                }

                $setting = SystemSetting::setValue(
                    $settingData['key'],
                    $settingData['value'],
                    $settingData['type'] ?? ($existingSetting?->type ?? 'string'),
                    [
                        'description' => $settingData['description'] ?? $existingSetting?->description,
                        'is_encrypted' => $settingData['is_encrypted'] ?? $existingSetting?->is_encrypted ?? false,
                        'is_system' => $settingData['is_system'] ?? $existingSetting?->is_system ?? false,
                        'category' => $settingData['category'] ?? $existingSetting?->category ?? 'general',
                    ]
                );

                $updated[] = ['key' => $setting->key, 'id' => $setting->id];
            } catch (\Exception $e) {
                $errors[] = ['key' => $settingData['key'], 'error' => $e->getMessage()];
            }
        }

        return response()->json([
            'success' => count($errors) === 0,
            'message' => count($updated).' configuraciones actualizadas.',
            'data' => ['updated' => $updated, 'errors' => $errors],
        ]);
    }

    public function getCategories(): JsonResponse
    {
        $categories = SystemSetting::select('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        return response()->json(['success' => true, 'data' => $categories]);
    }

    public function getPublicSettings(): JsonResponse
    {
        $settings = SystemSetting::where('is_encrypted', false)
            ->where('is_system', false)
            ->get()
            ->mapWithKeys(function ($setting) {
                return [
                    $setting->key => [
                        'value' => $setting->getProcessedValue(),
                        'type' => $setting->type,
                        'category' => $setting->category,
                        'description' => $setting->description,
                    ],
                ];
            });

        return response()->json(['success' => true, 'data' => $settings]);
    }
}
