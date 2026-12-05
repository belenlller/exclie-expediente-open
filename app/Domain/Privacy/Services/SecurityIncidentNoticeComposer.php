<?php

namespace App\Domain\Privacy\Services;

use App\Models\Organization;
use App\Models\SecurityIncident;
use App\Models\SecurityIncidentOrganization;
use Carbon\CarbonInterface;

/**
 * Arma el texto de un aviso con la plantilla de resources/views/notices/ y los datos del incidente: lenguaje llano, sin
 * nombres de personas (el incidente no los tiene) y sin datos clínicos. No envía nada.
 */
final class SecurityIncidentNoticeComposer
{
    public const TEMPLATES = [
        'patient' => 'views/notices/vulneracion-paciente.txt',
        'establishment' => 'views/notices/vulneracion-establecimiento.txt',
    ];

    public const EXCLIE = 'Exclie S.A. de C.V.';

    private const DEFAULT_TIMEZONE = 'America/Chihuahua';

    /** @return array{body: string, template_sha256: string, sender_party: string, recipient_label: string} */
    public function compose(SecurityIncident $incident, string $audience, ?SecurityIncidentOrganization $establishment, string $contact): array
    {
        $path = resource_path(self::TEMPLATES[$audience]);
        $template = (string) file_get_contents($path);
        $tz = $this->timezone($establishment);
        $orgName = $establishment?->organization_name;

        $values = [
            '{folio}' => (string) $incident->folio,
            '{contacto}' => $contact,
            '{resumen}' => $this->text($incident->holder_summary, 'Todavía estamos investigando qué pasó; te daremos más información en cuanto la tengamos.'),
            '{cuando}' => $this->when($incident, $tz),
            '{medidas}' => $this->text($incident->containment_measures, 'Estamos conteniendo el incidente. Te informaremos de las medidas en cuanto las tengamos.'),
        ];

        if ($audience === 'patient') {
            $responsible = $orgName ?? self::EXCLIE;
            $values += [
                '{responsable}' => $responsible,
                '{categorias}' => $this->categories($incident, true),
                '{recomendaciones}' => $this->text($incident->holder_recommendations, ''),
            ];
            $count = $establishment?->affected_patients_count;
            $label = $orgName
                ? 'Pacientes afectados de '.$orgName.($count !== null ? ' ('.($incident->counts_are_estimates ? 'aprox. ' : '').number_format($count).')' : '')
                : 'Titulares afectados (cuenta y portal de Exclie)';
            $sender = $orgName ? 'establishment' : 'exclie';
        } else {
            $values += [
                '{establecimiento}' => (string) $orgName,
                '{tipo}' => SecurityIncident::TYPES[$incident->type] ?? $incident->type,
                '{alcance}' => $this->scope($incident, $establishment),
                '{categorias}' => $this->categories($incident, false),
                '{valoracion}' => $this->assessment($incident),
            ];
            $label = 'Responsable de '.$orgName;
            $sender = 'exclie';
        }

        $body = trim(strtr($template, $values))."\n";

        return [
            'body' => $body,
            'template_sha256' => hash('sha256', $template),
            'sender_party' => $sender,
            'recipient_label' => mb_substr($label, 0, 255),
        ];
    }

    private function text(?string $value, string $fallback): string
    {
        $value = trim((string) $value);

        return $value !== '' ? $value : $fallback;
    }

    private function timezone(?SecurityIncidentOrganization $establishment): string
    {
        $tz = $establishment?->organization_id
            ? Organization::query()->whereKey($establishment->organization_id)->value('timezone')
            : null;

        return $tz ?: self::DEFAULT_TIMEZONE;
    }

    private function date(CarbonInterface $at, string $tz): string
    {
        return $at->copy()->setTimezone($tz)->locale('es')->translatedFormat('j \d\e F \d\e Y');
    }

    private function when(SecurityIncident $incident, string $tz): string
    {
        $detected = $this->date($incident->detected_at, $tz);
        if (! $incident->occurred_at) {
            return "Lo detectamos el {$detected}. Todavía no sabemos con exactitud cuándo ocurrió.";
        }
        $occurred = $this->date($incident->occurred_at, $tz);

        return $occurred === $detected
            ? "Ocurrió y lo detectamos el {$detected}."
            : "Ocurrió el {$occurred} y lo detectamos el {$detected}.";
    }

    private function categories(SecurityIncident $incident, bool $forHolder): string
    {
        $lines = [];
        foreach ((array) $incident->data_categories as $key) {
            $cat = SecurityIncident::DATA_CATEGORIES[$key] ?? null;
            if (! $cat) {
                continue;
            }
            $lines[] = '- '.($forHolder
                ? ucfirst($cat['holder'])
                : $cat['label'].($cat['sensitive'] ? ' (datos sensibles)' : ''));
        }

        return $lines ? implode("\n", $lines) : '- Datos personales (en revisión)';
    }

    private function scope(SecurityIncident $incident, ?SecurityIncidentOrganization $establishment): string
    {
        $count = $establishment?->affected_patients_count;
        $line = $count === null
            ? 'Todavía no sabemos cuántos pacientes de su establecimiento están afectados.'
            : ($incident->counts_are_estimates ? 'Aproximadamente ' : '').number_format($count).' '.($count === 1 ? 'paciente' : 'pacientes').' de su establecimiento'.($incident->counts_are_estimates ? ' (cifra estimada; la confirmaremos).' : '.');

        return $line.' Este aviso no incluye la lista de personas; se la entregamos por un medio seguro si la solicita.';
    }

    private function assessment(SecurityIncident $incident): string
    {
        $reason = trim((string) $incident->significance_reason);

        return match ($incident->significance) {
            'yes' => 'Consideramos que sí afecta de forma significativa los derechos de las personas. Razón: '.$reason,
            'no' => 'Consideramos que no afecta de forma significativa los derechos de las personas. Razón: '.$reason.' La decisión de avisar a sus pacientes es de su establecimiento.',
            default => 'Todavía la estamos evaluando. Le informaremos en cuanto la tengamos.',
        };
    }
}
