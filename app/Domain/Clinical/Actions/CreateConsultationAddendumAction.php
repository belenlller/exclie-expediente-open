<?php

namespace App\Domain\Clinical\Actions;

use App\Models\Consultation;
use App\Models\ConsultationAddendum;
use Illuminate\Support\Facades\DB;

final class CreateConsultationAddendumAction
{
    public function execute(Consultation $consultation, string $content): ConsultationAddendum
    {
        return DB::transaction(fn () => ConsultationAddendum::create([
            'consultation_id' => $consultation->id,
            'created_by_user_id' => auth()->id(),
            'content' => $content,
            'ip_address' => request()?->ip(),
            'user_agent' => mb_substr((string) request()?->userAgent(), 0, 255) ?: null,
        ]), attempts: 3);
    }
}
