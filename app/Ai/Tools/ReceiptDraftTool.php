<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Prepara un BORRADOR de recibo de honorarios. NO crea el recibo: la UI
 * muestra el borrador y el médico lo confirma (human-in-the-loop). La
 * creación real ocurre en POST /v2/residente/receipt/confirm.
 */
class ReceiptDraftTool implements Tool
{
    private const PAYMENT_METHODS = [
        'Efectivo', 'Transferencia', 'Tarjeta de Debito', 'Tarjeta de credito', 'Pago Electronico',
    ];

    public function __construct(
        private readonly User $user,
        private readonly ?Patient $patient = null,
    ) {}

    public function description(): string
    {
        return 'Prepara un borrador de recibo de honorarios para que el médico lo confirme. '
            .'Úsala cuando pidan generar/crear/imprimir un recibo. El recibo NO se crea hasta '
            .'que el médico confirme en pantalla. Después de llamarla, copia el bloque '
            .'```receipt-draft ...``` que te devuelve, EXACTAMENTE como viene, en tu respuesta.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'items' => $schema->array()->items($schema->object(fn ($s) => [
                'description' => $s->string()->description('Concepto, ej. "Consulta Subsecuente"')->required(),
                'quantity' => $s->integer()->description('Cantidad, default 1'),
                'unit_price' => $s->number()->description('Precio unitario en MXN')->required(),
            ]))->required(),
            'payment_method' => $schema->string()->enum(self::PAYMENT_METHODS)->required(),
            'patient_id' => $schema->integer()->description('Solo necesario en scope consultorio; en expediente se ignora (se usa el paciente actual)'),
            'consultation_id' => $schema->integer()->description('Consulta de origen si aplica'),
        ];
    }

    public function handle(Request $request): string
    {
        // En scope expediente el paciente está fijado por el servidor: la IA no lo elige.
        $patient = $this->patient;
        if ($patient === null && $request['patient_id']) {
            $patient = Patient::visibleTo($this->user)->find((int) $request['patient_id']);
        }

        if ($patient === null) {
            return json_encode(['error' => 'No hay paciente identificado. Pide al médico el nombre del paciente y búscalo, o indícale que abra el expediente.'], JSON_UNESCAPED_UNICODE);
        }

        $items = collect($request['items'] ?? [])
            ->filter(fn ($i) => ! empty($i['description']) && isset($i['unit_price']))
            ->map(fn ($i) => [
                'description' => (string) $i['description'],
                'quantity' => max(1, (int) ($i['quantity'] ?? 1)),
                'unit_price' => round((float) $i['unit_price'], 2),
                'subtotal' => round(max(1, (int) ($i['quantity'] ?? 1)) * (float) $i['unit_price'], 2),
            ])->values();

        if ($items->isEmpty()) {
            return json_encode(['error' => 'El borrador necesita al menos un concepto con precio.'], JSON_UNESCAPED_UNICODE);
        }

        $draft = [
            'type' => 'receipt_draft',
            'patient_id' => $patient->id,
            'patient_name' => trim("{$patient->first_name} {$patient->paternal_last_name} {$patient->maternal_last_name}"),
            'consultation_id' => $request['consultation_id'] ? (int) $request['consultation_id'] : null,
            'payment_method' => in_array($request['payment_method'], self::PAYMENT_METHODS, true) ? $request['payment_method'] : 'Efectivo',
            'items' => $items,
            'total' => round($items->sum('subtotal'), 2),
        ];

        return "Borrador listo. Incluye este bloque tal cual en tu respuesta:\n```receipt-draft\n"
            .json_encode($draft, JSON_UNESCAPED_UNICODE)
            ."\n```";
    }
}
