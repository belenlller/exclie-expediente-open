<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\PatientMeasurement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Mi Salud" (app móvil): bodega de biometría auto-reportada por el paciente.
 * CAPA REPORTADA — no es el registro clínico legal (PLAN_PORTAL_PACIENTE §2).
 */
class PatientHealthController extends Controller
{
    private const TYPES = ['bp', 'glucose', 'weight', 'pulse', 'sat', 'temp'];

    private function patient(Request $request): Patient
    {
        $user = $request->user();
        abort_unless($user->hasRole('Paciente'), 403);
        $p = $user->primaryPatientRecord();
        abort_if($p === null, 404, 'Tu cuenta aún no está ligada a un expediente.');

        return $p;
    }

    /** Últimas mediciones por tipo (para las tarjetas de Mi Salud). */
    public function index(Request $request): JsonResponse
    {
        $p = $this->patient($request);
        $latest = [];
        foreach (self::TYPES as $t) {
            $m = PatientMeasurement::where('patient_id', $p->id)->where('type', $t)
                ->orderByDesc('measured_at')->first();
            $latest[$t] = $m ? [
                'value' => (float) $m->value,
                'value2' => $m->value2 !== null ? (float) $m->value2 : null,
                'unit' => $m->unit,
                'measured_at' => $m->measured_at?->locale('es')->isoFormat('D MMM · H:mm'),
            ] : null;
        }

        return response()->json(['latest' => $latest]);
    }

    /** Historial de un tipo. */
    public function history(Request $request, string $type): JsonResponse
    {
        abort_unless(in_array($type, self::TYPES, true), 404);
        $p = $this->patient($request);
        $items = PatientMeasurement::where('patient_id', $p->id)->where('type', $type)
            ->orderByDesc('measured_at')->limit(90)->get()
            ->map(fn ($m) => [
                'id' => $m->id,
                'value' => (float) $m->value,
                'value2' => $m->value2 !== null ? (float) $m->value2 : null,
                'unit' => $m->unit,
                'measured_at' => $m->measured_at?->locale('es')->isoFormat('D MMM YYYY · H:mm'),
                'validated' => $m->validated_at !== null,
            ]);

        return response()->json(['type' => $type, 'items' => $items]);
    }

    /** El paciente agrega una medición → capa reportada. */
    public function store(Request $request): JsonResponse
    {
        $p = $this->patient($request);
        $v = $request->validate([
            'type' => 'required|in:'.implode(',', self::TYPES),
            'value' => 'required|numeric',
            'value2' => 'nullable|numeric',
            'note' => 'nullable|string|max:500',
        ]);

        $units = ['bp' => 'mmHg', 'glucose' => 'mg/dL', 'weight' => 'kg', 'pulse' => 'bpm', 'sat' => '%', 'temp' => '°C'];

        $m = PatientMeasurement::create([
            'patient_id' => $p->id,
            'user_id' => $request->user()->id,
            'type' => $v['type'],
            'value' => $v['value'],
            'value2' => $v['value2'] ?? null,
            'unit' => $units[$v['type']],
            'measured_at' => now(),
            'source' => 'patient',
            'note' => $v['note'] ?? null,
        ]);

        return response()->json(['ok' => true, 'id' => $m->id], 201);
    }
}
