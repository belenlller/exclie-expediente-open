<?php

namespace App\Domain\Clinical\Services\Printing;

use App\Models\Consultation;
use Carbon\Carbon;

/**
 * Valores de los campos de una plantilla "solo texto" a partir de una consulta.
 * Las llaves coinciden con las del diseñador de plantillas (patient_name, current_date, …).
 */
final class OverlayFieldValues
{
    /**
     * Catálogo de campos disponibles (llave => etiqueta) — lo usa el diseñador y el Residente.
     */
    public const FIELDS = [
        'patient_name' => 'Nombre del paciente',
        'patient_age' => 'Edad',
        'patient_sex' => 'Sexo',
        'patient_birth_date' => 'Fecha de nacimiento',
        'patient_phone' => 'Celular del paciente',
        'current_date' => 'Fecha (dd/mm/aaaa)',
        'date_long' => 'Fecha larga',
        'consultation_folio' => 'Folio de consulta',
        'diagnosis' => 'Diagnóstico',
        'prescriptions' => 'Medicamentos (lista, pagina)',
        'studies_list' => 'Estudios solicitados (lista, pagina)',
        'doctor_name' => 'Nombre del médico',
        'doctor_specialty' => 'Especialidad',
        'doctor_license' => 'Cédula profesional',
        'doctor_university' => 'Institución',
    ];

    /**
     * @return array<string, string|list<list<array{0: string, 1: bool}>>>
     */
    public function for(Consultation $consultation, $doctor): array
    {
        $patient = $consultation->patient;
        $tz = function_exists('orgTimezone') ? orgTimezone() : config('app.timezone');
        $date = Carbon::parse($consultation->consulted_at ?? $consultation->created_at)->timezone($tz);

        return [
            'patient_name' => $patient
                ? trim(implode(' ', array_filter([$patient->first_name, $patient->paternal_last_name, $patient->maternal_last_name])))
                : '',
            'patient_age' => $patient?->age !== null ? $patient->age.' años' : '',
            'patient_sex' => match ($patient?->sex) {
                'M' => 'Masculino',
                'F' => 'Femenino',
                default => '',
            },
            'patient_birth_date' => $patient?->birth_date ? Carbon::parse($patient->birth_date)->format('d/m/Y') : '',
            'patient_phone' => (string) ($patient?->mobile_phone ?? ''),
            'current_date' => $date->format('d/m/Y'),
            'date_long' => $date->locale('es')->isoFormat('D [de] MMMM [de] YYYY'),
            'consultation_folio' => '#'.$consultation->id,
            'diagnosis' => $this->diagnosis($consultation),
            'prescriptions' => $this->prescriptions($consultation),
            'studies_list' => $this->studies($consultation),
            'doctor_name' => $doctor ? trim(($doctor->professional_title ?? '').' '.($doctor->name ?? '')) : '',
            'doctor_specialty' => (string) ($doctor->specialty ?? ''),
            'doctor_license' => (string) ($doctor->professional_license ?? ''),
            'doctor_university' => (string) ($doctor->institution ?? ''),
        ];
    }

    private function diagnosis(Consultation $consultation): string
    {
        return ($consultation->diagnoses ?? collect())
            ->map(fn ($d) => $d->code_system === 'custom' || ! $d->code ? $d->description : $d->code.' - '.$d->description)
            ->filter()
            ->implode('; ');
    }

    /** @return list<list<array{0: string, 1: bool}>> */
    private function prescriptions(Consultation $consultation): array
    {
        return ($consultation->prescriptions ?? collect())->map(function ($p) {
            $name = trim(implode(' ', array_filter([$p->medication, $p->presentation])));
            $details = implode(' · ', array_filter([
                $p->dosage, $p->route, $p->frequency, $p->duration ? 'por '.$p->duration : null,
            ]));
            $item = [[$name, true]];
            if ($details !== '') {
                $item[] = [$details, false];
            }
            if (trim((string) $p->notes) !== '') {
                $item[] = [trim($p->notes), false];
            }

            return $item;
        })->values()->all();
    }

    /** @return list<list<array{0: string, 1: bool}>> */
    private function studies(Consultation $consultation): array
    {
        $items = [];
        foreach ($consultation->studyOrders ?? [] as $s) {
            $item = [[(string) $s->study_name, false]];
            if (trim((string) $s->instructions) !== '') {
                $item[] = [trim($s->instructions), false];
            }
            $items[] = $item;
        }
        if ($items === []) {
            // Órdenes de texto libre (v1 y médicos que no usan el catálogo de estudios).
            foreach ($consultation->orders ?? [] as $o) {
                $text = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", (string) $o->content))));
                if ($text !== '') {
                    $items[] = [[$text, false]];
                }
            }
        }

        return $items;
    }
}
