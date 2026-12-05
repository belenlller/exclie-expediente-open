<?php

namespace App\Domain\Identity\Services;

use App\Models\Consultation;
use App\Models\DoctorTeamMember;
use App\Models\Patient;
use App\Models\User;
use App\Models\UserLoginLog;
use Carbon\CarbonInterface;

class UserActivityMetricsService
{
    public function forUser(User $user): array
    {
        $loginsQuery = UserLoginLog::query()
            ->where('user_id', $user->id)
            ->where('status', 'success');

        $logins30d = (clone $loginsQuery)
            ->where('occurred_at', '>=', now()->subDays(30))
            ->count();

        $activeDays30d = (clone $loginsQuery)
            ->where('occurred_at', '>=', now()->subDays(30))
            ->selectRaw('DATE(occurred_at) as d')
            ->groupBy('d')
            ->get()
            ->count();

        $consultBase = Consultation::query()
            ->where('created_by_user_id', $user->id);

        $totalConsultations = (clone $consultBase)->count();
        $consultations30d = (clone $consultBase)
            ->where('created_at', '>=', now()->subDays(30))
            ->count();
        $firstConsultationAt = (clone $consultBase)->min('created_at');
        $firstConsultationCarbon = $firstConsultationAt ? \Illuminate\Support\Carbon::parse($firstConsultationAt) : null;

        $patientsCount = Patient::query()
            ->where('created_by_user_id', $user->id)
            ->count();

        $teamMembersCount = DoctorTeamMember::query()
            ->where('status', 'active')
            ->where(function ($q) use ($user) {
                $q->where('principal_user_id', $user->id)
                    ->orWhere('member_user_id', $user->id);
            })
            ->count();

        $whatsappUrl = $this->buildWhatsappUrl($user->mobile_phone);

        $lastLoginAt = $user->last_login_at;
        $lastLoginCarbon = $lastLoginAt instanceof CarbonInterface
            ? $lastLoginAt
            : ($lastLoginAt ? \Illuminate\Support\Carbon::parse($lastLoginAt) : null);

        return [
            'last_login_at' => $lastLoginCarbon?->toIso8601String(),
            'last_login_human' => $lastLoginCarbon?->locale('es')->diffForHumans(),
            'logins_30d' => $logins30d,
            'active_days_30d' => $activeDays30d,

            'total_consultations' => $totalConsultations,
            'consultations_30d' => $consultations30d,
            'first_consultation_at' => $firstConsultationCarbon?->toIso8601String(),
            'first_consultation_formatted' => $firstConsultationCarbon
                ? $firstConsultationCarbon->locale('es')->isoFormat('D MMM YYYY')
                : null,
            'patients_count' => $patientsCount,
            'team_members_count' => $teamMembersCount,
            'mobile_phone' => $user->mobile_phone ?: null,
            'whatsapp_url' => $whatsappUrl,
        ];
    }

    private function buildWhatsappUrl(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }

        $clean = preg_replace('/[^0-9]/', '', $phone) ?? '';

        if (str_starts_with($clean, '52') && strlen($clean) > 10) {
            $clean = substr($clean, 2);
        }

        if (strlen($clean) !== 10) {
            return null;
        }

        return "https://wa.me/521{$clean}";
    }
}
