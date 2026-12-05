<?php

namespace App\Mcp\Resources;

use App\Models\Consultation;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Contracts\HasUriTemplate;
use Laravel\Mcp\Server\Resource;

#[Title('Consultation Details')]
#[Description('Consulta completa con notas SOAP, signos vitales, diagnósticos y prescripciones')]
class ConsultationResource extends Resource implements HasUriTemplate
{
    protected string $mimeType = 'text/plain';

    public function uriTemplate(): string
    {
        return 'consultation://{id}';
    }

    public function handle(Request $request): Response
    {
        $id = $request->integer('id');
        $consultation = Consultation::with(['patient', 'doctor', 'diagnoses', 'prescriptions', 'vaccines'])->find($id);

        if (! $consultation) {
            return Response::error('Consulta no encontrada');
        }

        // Sin usuario no hay acceso (antes, sin usuario, pasaba). Y la misma visibilidad que el expediente: sin
        // view_all_consultations solo las consultas que el usuario escribió, con el mismo mensaje que si no existiera
        // (B3, 2026-11-29). Hoy esta clase no carga con laravel/mcp v0.6.7 (firma de uriTemplate()); el filtro queda
        // puesto para cuando se corrija y AccesoIaRecursosMcpTest lo prueba sobre una copia cargable.
        $user = $request->user();
        if (! $user || ! $consultation->patient || ! $consultation->patient->isAccessibleBy($user)) {
            return Response::error('Sin acceso a este paciente');
        }

        $ownerId = app(\App\Domain\Clinical\Services\ClinicalAiAccess::class)->consultationOwnerFilter($consultation->patient, $user);
        if ($ownerId !== null && (int) $consultation->created_by_user_id !== $ownerId) {
            return Response::error('Consulta no encontrada');
        }

        $text = "# Consulta #{$consultation->id}\n";
        $text .= "Fecha: {$consultation->consulted_at} | Tipo: {$consultation->visit_kind}\n";
        $text .= "Paciente: {$consultation->patient->full_name}\n";
        $text .= "Médico: {$consultation->doctor->name}\n";
        $text .= "Estado: ".($consultation->is_approved ? 'Aprobada' : 'Pendiente')."\n\n";

        $text .= "## Signos Vitales\n";
        $text .= "FC: {$consultation->pulse} | PA: {$consultation->bp_systolic}/{$consultation->bp_diastolic}\n";
        $text .= "FR: {$consultation->respiratory_rate} | Temp: {$consultation->temperature_c}°C\n";
        $text .= "SpO2: {$consultation->oxygen_saturation}% | Glucosa: {$consultation->glucose_mg_dl} mg/dL\n";
        $text .= "Peso: {$consultation->weight_kg} kg | Talla: {$consultation->height_m} m | IMC: {$consultation->bmi}\n\n";

        $text .= "## Nota SOAP\n";
        $text .= "**Motivo:** {$consultation->reason}\n";
        $text .= "**Subjetivo:** {$consultation->subjective}\n";
        $text .= "**Objetivo:** {$consultation->objective}\n";
        $text .= "**Análisis:** {$consultation->assessment}\n";
        $text .= "**Plan:** {$consultation->plan}\n\n";

        $text .= "## Diagnósticos\n";
        foreach ($consultation->diagnoses as $dx) {
            $primary = $dx->is_primary ? ' ★' : '';
            $text .= "- [{$dx->code}] {$dx->description}{$primary}\n";
        }

        $text .= "\n## Prescripciones\n";
        foreach ($consultation->prescriptions as $rx) {
            $text .= "- {$rx->medication} {$rx->dosage} | {$rx->frequency} x {$rx->duration} | Vía: {$rx->route}\n";
        }

        $text .= "\n## Vacunas\n";
        foreach ($consultation->vaccines as $vax) {
            $text .= "- {$vax->vaccine_name} | Dosis: {$vax->dose_type} | Lote: {$vax->lot_number} | Fab: {$vax->manufacturer}\n";
        }

        return Response::text($text);
    }
}
