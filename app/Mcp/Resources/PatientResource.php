<?php

namespace App\Mcp\Resources;

use App\Models\Patient;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Contracts\HasUriTemplate;
use Laravel\Mcp\Server\Resource;

#[Title('Patient Profile')]
#[Description('Perfil completo del paciente incluyendo datos demográficos, antecedentes, alergias y seguros')]
class PatientResource extends Resource implements HasUriTemplate
{
    protected string $mimeType = 'text/plain';

    public function uriTemplate(): string
    {
        return 'patient://{id}';
    }

    public function handle(Request $request): Response
    {
        $id = $request->integer('id');
        $patient = Patient::with(['antecedents', 'allergies', 'insurances'])->find($id);

        if (! $patient) {
            return Response::error('Paciente no encontrado');
        }

        // Sin usuario no hay acceso: antes, sin usuario, pasaba (B3, 2026-11-29). El perfil no lleva consultas. Hoy esta
        // clase no carga con laravel/mcp v0.6.7 (firma de uriTemplate()); AccesoIaRecursosMcpTest la prueba en copia.
        $user = $request->user();
        if (! $user || ! $patient->isAccessibleBy($user)) {
            return Response::error('Sin acceso a este paciente');
        }

        $text = "# Paciente: {$patient->full_name}\n";
        $text .= "ID: {$patient->id} | CURP: {$patient->curp}\n";
        $text .= "Sexo: {$patient->sex} | Nacimiento: {$patient->birth_date} | Edad: {$patient->age} años\n";
        $text .= "Tipo sangre: {$patient->blood_type} | Nacionalidad: {$patient->nationality}\n";
        $text .= "Tel: {$patient->mobile_phone} | Email: {$patient->email}\n";
        $text .= "Dirección: {$patient->street}, {$patient->municipality}, {$patient->state} CP {$patient->postal_code}\n";
        $text .= "Contacto emergencia: {$patient->emergency_contact_name} ({$patient->emergency_contact_phone})\n\n";

        $text .= "## Antecedentes\n";
        foreach ($patient->antecedents as $ant) {
            $denied = $ant->is_denied ? ' (Negado)' : '';
            $text .= "- [{$ant->type}] {$ant->description}{$denied}\n";
        }

        $text .= "\n## Alergias\n";
        foreach ($patient->allergies as $allergy) {
            $status = $allergy->is_active ? 'Activa' : 'Inactiva';
            $text .= "- {$allergy->allergen}: {$allergy->reaction} ({$status})\n";
        }

        $text .= "\n## Seguros\n";
        foreach ($patient->insurances as $ins) {
            $text .= "- {$ins->insurance_company} | Póliza: {$ins->policy_number} | Vigencia: {$ins->effective_date} - {$ins->expiration_date}\n";
        }

        return Response::text($text);
    }
}
