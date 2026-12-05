<?php

namespace App\Domain\Scheduling\Services;

use App\Models\Appointment;
use App\Models\Organization;
use Carbon\Carbon;

/**
 * Datos y textos de los recordatorios de cita (correo automático + WhatsApp asistido).
 *
 * Exclie NO tiene API de WhatsApp: el canal WhatsApp es un enlace `wa.me` que abre
 * recepción con el mensaje prellenado (mismo patrón que el envío de dietas).
 *
 * Minimización de datos (LFPDPPP): el mensaje lleva solo nombre de pila, fecha/hora,
 * médico, lugar o enlace de videollamada y teléfono del consultorio. Nunca motivo,
 * tipo de cita, notas ni diagnósticos.
 */
class AppointmentReminderService
{
    public const DEFAULT_TZ = 'America/Chihuahua';

    public function organizationFor(Appointment $appointment): ?Organization
    {
        return $appointment->doctorProfile?->organization ?? $appointment->patient?->organization;
    }

    public function timezoneFor(Appointment $appointment): string
    {
        return $this->organizationFor($appointment)?->timezone ?: self::DEFAULT_TZ;
    }

    public function organizationEnabled(Appointment $appointment): bool
    {
        $org = $this->organizationFor($appointment);

        return $org === null || $org->appointment_reminders_enabled !== false;
    }

    public function patientOptedOut(Appointment $appointment): bool
    {
        return (bool) $appointment->patient?->appointment_reminders_opt_out;
    }

    public function email(Appointment $appointment): ?string
    {
        $email = trim((string) $appointment->patient?->email);

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /** Teléfono de WhatsApp normalizado (formato internacional MX, solo dígitos) o null. */
    public function whatsappPhone(Appointment $appointment): ?string
    {
        foreach ([$appointment->phone, $appointment->patient?->mobile_phone, $appointment->phone2] as $raw) {
            $normalized = self::normalizeMxPhone($raw);
            if ($normalized) {
                return $normalized;
            }
        }

        return null;
    }

    public static function normalizeMxPhone(?string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw);
        if ($digits === '') {
            return null;
        }

        // Prefijos de marcación nacional antiguos (044/045 celular, 01 larga distancia).
        $digits = preg_replace('/^(044|045|01)(?=\d{10}$)/', '', $digits);

        if (strlen($digits) === 10) {
            return '52'.$digits;
        }
        if (strlen($digits) === 12 && str_starts_with($digits, '52')) {
            return $digits;
        }
        if (strlen($digits) === 13 && str_starts_with($digits, '521')) {
            return '52'.substr($digits, 3);
        }

        return null;
    }

    /**
     * Datos ya formateados (zona de la organización, en español) para correo y WhatsApp.
     *
     * @return array<string, string|null|bool>
     */
    public function context(Appointment $appointment): array
    {
        $tz = $this->timezoneFor($appointment);
        $org = $this->organizationFor($appointment);
        $start = Carbon::parse($appointment->start)->timezone($tz)->locale('es');
        $doctorUser = $appointment->doctorProfile?->user ?? $appointment->user;

        return [
            'patient_first_name' => $this->firstName($appointment),
            'doctor_name' => $this->doctorName($appointment),
            'date_label' => $start->translatedFormat('l j \d\e F \d\e Y'),
            'time_label' => $start->format('g:i').' '.($start->hour < 12 ? 'a. m.' : 'p. m.'),
            'timezone' => $tz,
            'is_telemedicine' => (bool) $appointment->is_telemedicine,
            'meet_link' => $appointment->is_telemedicine ? $appointment->google_meet_link : null,
            'address' => $this->clean($doctorUser?->consultory_address) ?: $this->clean($org?->address),
            'office_phone' => $this->clean($doctorUser?->consultory_phone)
                ?: $this->clean($appointment->doctorProfile?->phone)
                ?: $this->clean($org?->phone),
            'organization_name' => $this->clean($org?->name) ?: 'su consultorio',
        ];
    }

    public function whatsappText(Appointment $appointment): string
    {
        $c = $this->context($appointment);
        $name = $c['patient_first_name'] ? "Hola {$c['patient_first_name']}" : 'Hola';

        $text = "{$name}, le recordamos su cita con {$c['doctor_name']} el {$c['date_label']} a las {$c['time_label']}.";

        if ($c['is_telemedicine'] && $c['meet_link']) {
            $text .= "\n\nSu cita es por videollamada: {$c['meet_link']}";
        } elseif ($c['address']) {
            $text .= "\n\nDirección: {$c['address']}";
        }

        $text .= "\n\nSi necesita cancelar o cambiar su cita, por favor responda este mensaje"
            .($c['office_phone'] ? " o llame al {$c['office_phone']}" : '').'. ¡Gracias!';

        return $text;
    }

    public function whatsappUrl(Appointment $appointment): ?string
    {
        $phone = $this->whatsappPhone($appointment);

        return $phone ? 'https://wa.me/'.$phone.'?text='.rawurlencode($this->whatsappText($appointment)) : null;
    }

    /**
     * Fila para el panel "Recordatorios de mañana" de recepción.
     *
     * @return array<string, mixed>
     */
    public function panelRow(Appointment $appointment): array
    {
        $tz = $this->timezoneFor($appointment);
        $email = $this->email($appointment);
        $phone = $this->whatsappPhone($appointment);
        $optedOut = $this->patientOptedOut($appointment);

        return [
            'id' => $appointment->id,
            'time' => Carbon::parse($appointment->start)->timezone($tz)->format('H:i'),
            'patient_id' => $appointment->patient_id,
            'patient_name' => $appointment->patient_display_name,
            'doctor_name' => $this->doctorName($appointment),
            'status' => $appointment->status,
            'status_label' => $appointment->status_label,
            'is_legacy' => $appointment->legacy_id !== null,
            'has_email' => $email !== null,
            'phone' => $phone,
            'contact' => $phone ? 'whatsapp' : ($email ? 'email' : 'none'),
            'opted_out' => $optedOut,
            'email_sent_at' => optional($appointment->reminder_sent_at)->timezone($tz)?->format('d/m H:i'),
            'whatsapp_reminded_at' => optional($appointment->whatsapp_reminded_at)->timezone($tz)?->format('d/m H:i'),
            'whatsapp_url' => $optedOut ? null : $this->whatsappUrl($appointment),
        ];
    }

    private function firstName(Appointment $appointment): ?string
    {
        $name = $appointment->patient?->first_name ?: $appointment->patient_name;
        $first = trim((string) strtok(trim((string) $name), ' '));

        return $first !== '' ? mb_convert_case(mb_strtolower($first), MB_CASE_TITLE) : null;
    }

    private function doctorName(Appointment $appointment): string
    {
        $doctor = $appointment->doctorProfile;
        $user = $doctor?->user ?? $appointment->user;
        $title = trim((string) ($user?->professional_title ?: 'Dr.'));

        $name = $doctor && trim((string) $doctor->first_name) !== ''
            ? trim($doctor->first_name.' '.$doctor->paternal_last_name)
            : trim((string) $user?->name);

        return $name !== '' ? trim($title.' '.$name) : 'su médico';
    }

    private function clean(?string $value): ?string
    {
        $value = trim(preg_replace('/\s+/', ' ', strip_tags((string) $value)));

        return $value !== '' ? $value : null;
    }
}
