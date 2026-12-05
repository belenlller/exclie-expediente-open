<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Perfil del paciente (app móvil): datos de CONTACTO editables libremente
 * (decisión de producto 2026-07-13) + idioma + créditos. Identidad legal
 * (nombre, CURP, fecha nac.) NO editable aquí. Cambios en bitácora.
 */
class PatientProfileController extends Controller
{
    private const EDITABLE = [
        'mobile_phone', 'home_phone', 'email',
        'emergency_contact_name', 'emergency_phone', 'emergency_contact_relationship',
        'address_street', 'address_ext_number', 'address_int_number',
        'address_neighborhood', 'address_postal_code', 'address_reference',
    ];

    private function patient(Request $request): Patient
    {
        $user = $request->user();
        abort_unless($user->hasRole('Paciente'), 403);
        $p = $user->primaryPatientRecord();
        abort_if($p === null, 404, 'Tu cuenta aún no está ligada a un expediente.');

        return $p;
    }

    public function show(Request $request): JsonResponse
    {
        $p = $this->patient($request);
        $user = $request->user();
        $wallet = app(\App\Domain\Billing\Services\AiCreditService::class)->ensureWalletExists($user);

        return response()->json([
            'identity' => [ // solo lectura
                'name' => trim($p->first_name.' '.$p->paternal_last_name.' '.$p->maternal_last_name),
                'sex' => $p->sex,
            ],
            'contact' => collect(self::EDITABLE)->mapWithKeys(fn ($f) => [$f => $p->{$f}])->all(),
            'preferred_language' => $user->preferred_language ?? 'es',
            'credits' => (float) $wallet->balance,
            'photo_url' => $p->photo_url, // ruta relativa /storage/...; la app la prefija con API_BASE
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $p = $this->patient($request);
        $rules = collect(self::EDITABLE)->mapWithKeys(fn ($f) => [
            $f => $f === 'email' ? 'nullable|email|max:150' : 'nullable|string|max:150',
        ])->all();
        $data = $request->validate($rules);

        $p->fill($data);
        $changed = array_keys($p->getDirty());
        $p->save();

        Log::info('AppMovil: perfil de contacto editado', [
            'user_id' => $request->user()->id, 'patient_id' => $p->id, 'fields' => $changed,
        ]);

        return response()->json(['ok' => true, 'changed' => $changed]);
    }

    public function setLanguage(Request $request): JsonResponse
    {
        $v = $request->validate(['preferred_language' => 'required|in:es,en,fr,ja,ko']);
        $request->user()->update(['preferred_language' => $v['preferred_language']]);

        return response()->json(['ok' => true]);
    }

    /**
     * Foto de perfil del paciente (app móvil): tomada con la cámara o del
     * carrete. Se guarda en el disco público; getPhotoUrlAttribute la sirve.
     */
    public function uploadPhoto(Request $request): JsonResponse
    {
        $p = $this->patient($request);
        $request->validate(['photo' => 'required|image|mimes:jpeg,jpg,png,webp|max:8192']);

        if ($p->profile_photo_path
            && \Illuminate\Support\Facades\Storage::disk('public')->exists($p->profile_photo_path)) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($p->profile_photo_path);
        }

        $path = $request->file('photo')->store('patient-photos', 'public');
        $p->update(['profile_photo_path' => $path]);

        return response()->json(['ok' => true, 'photo_url' => $p->fresh()->photo_url]);
    }
}
