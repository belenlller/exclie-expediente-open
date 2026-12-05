<?php

namespace App\Domain\Privacy\Services;

use App\Models\Organization;
use App\Models\SecurityIncident;
use App\Models\SecurityIncidentEvent;
use App\Models\SecurityIncidentNotice;
use App\Models\User;
use Carbon\Carbon;

/**
 * Lo que la pantalla del registro de vulneraciones recibe. Solo campos del incidente, cuentas y nombres de
 * establecimientos y del personal de Exclie que lo atiende: ningún dato de pacientes ni datos clínicos.
 */
final class SecurityIncidentPresenter
{
    public const FIELD_LABELS = [
        'title' => 'Título',
        'type' => 'Tipo',
        'status' => 'Estado',
        'detected_at' => 'Detección',
        'occurred_at' => 'Ocurrencia',
        'description' => 'Descripción',
        'data_categories' => 'Categorías de datos',
        'establishments' => 'Establecimientos y pacientes afectados',
        'affected_staff_count' => 'Cuentas del personal afectadas',
        'counts_are_estimates' => 'Cifras estimadas',
        'containment_measures' => 'Medidas tomadas',
        'holder_summary' => 'Resumen para los titulares',
        'holder_recommendations' => 'Recomendaciones para los titulares',
        'post_review' => 'Revisión posterior',
        'significance' => 'Afectación significativa',
        'significance_factors' => 'Factores',
        'significance_reason' => 'Razón',
        'notice' => 'Aviso',
        'audience' => 'Destinatario',
        'recipient_label' => 'Para',
        'sender_party' => 'Lo envía',
        'sent_at' => 'Enviado',
        'sent_channel' => 'Medio',
        'sent_recipients_count' => 'Destinatarios',
    ];

    public static function summary(SecurityIncident $incident): array
    {
        return [
            'uuid' => $incident->uuid,
            'folio' => $incident->folio,
            'title' => $incident->title,
            'type' => $incident->type,
            'type_label' => SecurityIncident::TYPES[$incident->type] ?? $incident->type,
            'status' => $incident->status,
            'status_label' => SecurityIncident::STATUSES[$incident->status] ?? $incident->status,
            'significance' => $incident->significance,
            'significance_label' => SecurityIncident::SIGNIFICANCE[$incident->significance] ?? $incident->significance,
            'detected_at' => $incident->detected_at?->toIso8601String(),
            'occurred_at' => $incident->occurred_at?->toIso8601String(),
            'affected_patients_total' => $incident->affectedPatientsTotal(),
            'affected_staff_count' => $incident->affected_staff_count,
            'counts_are_estimates' => (bool) $incident->counts_are_estimates,
            'establishments_count' => $incident->establishments->count(),
            'notices_pending' => $incident->relationLoaded('notices') ? $incident->notices->filter(fn ($n) => ! $n->isSent())->count() : null,
        ];
    }

    public static function detail(SecurityIncident $incident): array
    {
        $tz = orgTimezone();

        return self::summary($incident) + [
            'description' => $incident->description,
            'data_categories' => array_values((array) $incident->data_categories),
            'containment_measures' => $incident->containment_measures,
            'holder_summary' => $incident->holder_summary,
            'holder_recommendations' => $incident->holder_recommendations,
            'post_review' => $incident->post_review,
            'significance_factors' => array_values((array) $incident->significance_factors),
            'significance_reason' => $incident->significance_reason,
            'significance_decided_at' => $incident->significance_decided_at?->toIso8601String(),
            'closed_at' => $incident->closed_at?->toIso8601String(),
            'created_at' => $incident->created_at?->toIso8601String(),
            'detected_at_local' => $incident->detected_at?->copy()->setTimezone($tz)->format('Y-m-d\TH:i'),
            'occurred_at_local' => $incident->occurred_at?->copy()->setTimezone($tz)->format('Y-m-d\TH:i'),
            'establishments' => $incident->establishments->map(fn ($e) => [
                'organization_id' => $e->organization_id,
                'organization_name' => $e->organization_name,
                'affected_patients_count' => $e->affected_patients_count,
            ])->values()->all(),
        ];
    }

    public static function notices(SecurityIncident $incident): array
    {
        $users = self::userNames($incident->notices->pluck('generated_by_user_id')->merge($incident->notices->pluck('sent_recorded_by')));

        return $incident->notices->map(fn (SecurityIncidentNotice $n) => [
            'uuid' => $n->uuid,
            'audience' => $n->audience,
            'audience_label' => SecurityIncidentNotice::AUDIENCES[$n->audience] ?? $n->audience,
            'organization_id' => $n->organization_id,
            'sender_party' => $n->sender_party,
            'sender_label' => SecurityIncidentNotice::SENDER_PARTIES[$n->sender_party] ?? $n->sender_party,
            'recipient_label' => $n->recipient_label,
            'contact' => $n->contact,
            'body' => $n->body,
            'body_sha256' => $n->body_sha256,
            'generated_at' => $n->created_at?->toIso8601String(),
            'generated_by' => $users[$n->generated_by_user_id] ?? null,
            'sent' => $n->isSent(),
            'sent_at' => $n->sent_at?->toIso8601String(),
            'sent_channel_label' => $n->sent_channel ? (SecurityIncidentNotice::CHANNELS[$n->sent_channel] ?? $n->sent_channel) : null,
            'sent_recipients_count' => $n->sent_recipients_count,
            'sent_note' => $n->sent_note,
            'sent_recorded_by' => $users[$n->sent_recorded_by] ?? null,
        ])->values()->all();
    }

    public static function events(SecurityIncident $incident): array
    {
        $users = self::userNames($incident->events->pluck('user_id'));

        return $incident->events->map(fn (SecurityIncidentEvent $e) => [
            'id' => $e->id,
            'event' => $e->event,
            'event_label' => SecurityIncidentEvent::EVENTS[$e->event] ?? $e->event,
            'user' => $users[$e->user_id] ?? null,
            'note' => $e->note,
            'created_at' => $e->created_at?->toIso8601String(),
            'changes' => collect((array) $e->changes)->map(fn ($pair, $field) => [
                'field' => self::FIELD_LABELS[$field] ?? $field,
                'from' => self::humanize($field, $pair[0] ?? null),
                'to' => self::humanize($field, $pair[1] ?? null),
            ])->values()->all(),
        ])->values()->all();
    }

    public static function options(): array
    {
        $pairs = fn (array $map) => collect($map)->map(fn ($label, $value) => ['value' => $value, 'title' => is_array($label) ? $label['label'] : $label])->values()->all();

        return [
            'types' => $pairs(SecurityIncident::TYPES),
            'statuses' => $pairs(SecurityIncident::STATUSES),
            'categories' => collect(SecurityIncident::DATA_CATEGORIES)->map(fn ($c, $k) => ['value' => $k, 'title' => $c['label'], 'sensitive' => $c['sensitive']])->values()->all(),
            'factors' => $pairs(SecurityIncident::SIGNIFICANCE_FACTORS),
            'channels' => $pairs(SecurityIncidentNotice::CHANNELS),
            'audiences' => $pairs(SecurityIncidentNotice::AUDIENCES),
            'organizations' => Organization::query()->orderBy('name')->limit(2000)->get(['id', 'name'])
                ->map(fn ($o) => ['value' => $o->id, 'title' => $o->name])->values()->all(),
            'default_contact' => (string) config('privacy.contact_email'),
            'now_local' => now()->setTimezone(orgTimezone())->format('Y-m-d\TH:i'),
        ];
    }

    private static function userNames($ids): array
    {
        $ids = collect($ids)->filter()->unique()->values();

        return $ids->isEmpty() ? [] : User::withTrashed()->whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    private static function humanize(string $field, mixed $value): ?string
    {
        if ($value === null || $value === [] || $value === '') {
            return null;
        }

        return match ($field) {
            'type' => SecurityIncident::TYPES[$value] ?? (string) $value,
            'status' => SecurityIncident::STATUSES[$value] ?? (string) $value,
            'significance' => SecurityIncident::SIGNIFICANCE[$value] ?? (string) $value,
            'data_categories' => collect((array) $value)->map(fn ($k) => SecurityIncident::DATA_CATEGORIES[$k]['label'] ?? $k)->implode(', '),
            'significance_factors' => collect((array) $value)->map(fn ($k) => SecurityIncident::SIGNIFICANCE_FACTORS[$k] ?? $k)->implode('; '),
            'establishments' => collect((array) $value)->map(fn ($n, $name) => $name.': '.($n === null ? 'sin cifra' : number_format((int) $n)))->implode('; '),
            'counts_are_estimates' => $value ? 'Sí' : 'No',
            'audience' => SecurityIncidentNotice::AUDIENCES[$value] ?? (string) $value,
            'sender_party' => SecurityIncidentNotice::SENDER_PARTIES[$value] ?? (string) $value,
            'sent_channel' => SecurityIncidentNotice::CHANNELS[$value] ?? (string) $value,
            'detected_at', 'occurred_at', 'sent_at' => Carbon::parse((string) $value, 'UTC')->setTimezone(orgTimezone())->format('d/m/Y H:i'),
            default => is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE),
        };
    }
}
