<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Receipt;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ReceiptController extends Controller
{
    private const PAYMENT_METHODS = [
        'Efectivo',
        'Transferencia',
        'Tarjeta de Debito',
        'Tarjeta de credito',
        'Pago Electronico',
    ];

    /**
     * Listar recibos del usuario
     */
    public function index(Request $request)
    {
        $receipts = Receipt::query()
            ->where('user_id', auth()->id())
            ->with('patient:id,first_name,paternal_last_name,maternal_last_name')
            ->orderBy('issued_at', 'desc')
            ->paginate(15);

        return Inertia::render('Admin/Receipts/Index', [
            'receipts' => $receipts,
        ]);
    }

    /**
     * Mostrar formulario de creación
     */
    public function create(Request $request)
    {
        $prefilledData = [];

        if ($request->has('consultation_id')) {
            $consultation = \App\Models\Consultation::with(['patient', 'service'])->find($request->consultation_id);

            if ($consultation) {
                $orgId = (int) (auth()->user()->current_organization_id ?? 0);
                $consultOrgId = (int) $consultation->organization_id;
                $isPrivileged = auth()->user()->hasRole(['Super Admin', 'Administrador']);
                
                if (!$isPrivileged && $orgId > 0 && $consultOrgId > 0 && $consultOrgId !== $orgId) {
                    abort(404);
                }

                abort_unless($isPrivileged || (int) ($consultation->created_by_user_id ?? 0) === (int) auth()->id(), 403);

                $prefilledData = [
                    'patient_id' => $consultation->patient_id,
                    'patient' => $consultation->patient,
                    'consultation_id' => $consultation->id,
                    'items' => [
                        [
                            'description' => $consultation->service?->name ?? 'Consulta Médica',
                            'quantity' => 1,
                            'unit_price' => $consultation->consult_charge ?? 0,
                            'subtotal' => $consultation->consult_charge ?? 0,
                        ],
                    ],
                    'notes' => 'Generado a partir de la consulta del '.$consultation->created_at->format('d/m/Y'),
                ];
            }
        }

        return Inertia::render('Admin/Receipts/Create', [
            'prefilledData' => $prefilledData,
            'paymentMethods' => self::PAYMENT_METHODS,
            'services' => \App\Models\MedicalService::where('user_id', auth()->id())
                ->orderBy('name')
                ->get(['id', 'name', 'type', 'price', 'code']),
        ]);
    }

    /**
     * Guardar nuevo recibo
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'consultation_id' => 'nullable|integer|exists:consultations,id',
            'issued_at' => 'required|date',
            'payment_method' => 'required|string|in:'.implode(',', self::PAYMENT_METHODS),
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.description' => 'required|string|max:255',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.unit_price' => 'required|numeric|min:0',
        ]);

        // El paciente debe ser uno que el usuario ve (mismo scope que la pantalla) y la consulta, de ese paciente. Antes
        // `exists` aceptaba cualquier id: se emitían recibos a pacientes ajenos y se colgaban de consultas de otro médico
        // (Consultation::receipt) (revisión de seguridad 2026-11-23).
        abort_unless(\App\Models\Patient::query()->whereKey($validated['patient_id'])->exists(), 404);
        if (! empty($validated['consultation_id'])) {
            abort_unless(\App\Models\Consultation::query()->whereKey($validated['consultation_id'])
                ->where('patient_id', $validated['patient_id'])->exists(), 404);
        }

        // Calcular subtotales y total
        $totalAmount = 0;
        foreach ($validated['items'] as &$item) {
            $item['subtotal'] = $item['quantity'] * $item['unit_price'];
            $totalAmount += $item['subtotal'];
        }

        // Generar folio
        $folio = Receipt::generateNextFolio(auth()->id());

        // Crear recibo con items en transacción
        $receipt = DB::transaction(function () use ($validated, $folio, $totalAmount) {
            $receipt = Receipt::create([
                'user_id' => auth()->id(),
                'patient_id' => $validated['patient_id'],
                'consultation_id' => $validated['consultation_id'] ?? null,
                'folio' => $folio,
                'total_amount' => $totalAmount,
                'payment_method' => $validated['payment_method'],
                'notes' => $validated['notes'],
                'issued_at' => $validated['issued_at'],
            ]);

            // Crear items
            foreach ($validated['items'] as $item) {
                $receipt->items()->create($item);
            }

            return $receipt;
        });

        return redirect()
            ->route('admin.receipts.show', $receipt)
            ->with('success', 'Recibo generado exitosamente');
    }

    /**
     * Ver detalle de recibo
     */
    public function show(Receipt $receipt)
    {
        // Verificar propiedad
        if ($receipt->user_id !== auth()->id()) {
            abort(403, 'No tienes permiso para ver este recibo');
        }

        $receipt->load(['patient', 'items']);

        return Inertia::render('Admin/Receipts/Show', [
            'receipt' => $receipt,
        ]);
    }

    /**
     * Generar y descargar PDF
     */
    public function pdf(Receipt $receipt)
    {
        // Verificar propiedad
        if ($receipt->user_id !== auth()->id()) {
            abort(403, 'No tienes permiso para descargar este recibo');
        }

        // Cargar relaciones
        $receipt->load(['patient', 'items', 'user']);

        // Obtener datos del médico
        $doctor = $receipt->user;

        // Generar PDF
        $pdf = Pdf::loadView('receipts.pdf', [
            'receipt' => $receipt,
            'doctor' => $doctor,
        ]);

        // Configurar opciones
        $pdf->setPaper('letter', 'portrait');

        // Descargar
        return $pdf->download("recibo-{$receipt->folio}.pdf");
    }

    /**
     * Eliminar recibo
     */
    public function destroy(Receipt $receipt)
    {
        // Verificar propiedad
        if ($receipt->user_id !== auth()->id()) {
            abort(403, 'No tienes permiso para eliminar este recibo');
        }

        $receipt->delete();

        return redirect()
            ->route('admin.receipts.index')
            ->with('success', 'Recibo eliminado exitosamente');
    }
}
