<?php

namespace App\Domain\Scheduling\Actions;

use App\Domain\Scheduling\Services\AppointmentReminderService;
use App\Models\Appointment;
use App\Models\User;
use Carbon\Carbon;

/**
 * Panel "Recordatorios de mañana" para recepción: citas del día indicado (default:
 * mañana, zona de la organización) de las agendas que el usuario administra, con su
 * canal de contacto (WhatsApp wa.me / correo / sin forma de contacto) y estado.
 */
final class BuildReminderPanelAction
{
    public function __construct(private readonly AppointmentReminderService $reminders) {}

    /** @return array<string, mixed> */
    public function execute(User $user, ?string $date = null): array
    {
        $tz = orgTimezone();
        $day = $date
            ? Carbon::createFromFormat('Y-m-d', $date, $tz)->startOfDay()
            : Carbon::now($tz)->addDay()->startOfDay();

        $rows = Appointment::query()
            ->with(['patient.organization', 'doctorProfile.organization', 'doctorProfile.user', 'user'])
            ->visibleInAgendaOf($user)
            ->whereBetween('start', [
                $day->copy()->utc()->format('Y-m-d H:i:s'),
                $day->copy()->endOfDay()->utc()->format('Y-m-d H:i:s'),
            ])
            ->whereNotIn('status', [Appointment::STATUS_CANCELED, Appointment::STATUS_NO_SHOW])
            ->orderBy('start')
            ->get()
            ->map(fn (Appointment $a) => $this->reminders->panelRow($a))
            ->values();

        $org = $user->currentOrganization;

        return [
            'date' => $day->format('Y-m-d'),
            'date_label' => $day->copy()->locale('es')->translatedFormat('l j \d\e F'),
            'org_reminders_enabled' => $org?->appointment_reminders_enabled !== false,
            'can_manage_org_setting' => $org !== null && $user->hasAnyRole(['Super Admin', 'Administrador', 'Médico']),
            'summary' => [
                'total' => $rows->count(),
                'whatsapp' => $rows->where('contact', 'whatsapp')->count(),
                'email_only' => $rows->where('contact', 'email')->count(),
                'no_contact' => $rows->where('contact', 'none')->count(),
                'reminded' => $rows->filter(fn ($r) => $r['email_sent_at'] || $r['whatsapp_reminded_at'])->count(),
                'opted_out' => $rows->where('opted_out', true)->count(),
            ],
            'rows' => $rows,
        ];
    }
}
