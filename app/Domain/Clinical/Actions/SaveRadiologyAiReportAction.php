<?php

namespace App\Domain\Clinical\Actions;

use App\Models\RadiologyAiReport;
use Illuminate\Support\Facades\DB;

class SaveRadiologyAiReportAction
{
    public function __invoke(int $uploadId, array $data): RadiologyAiReport
    {
        return DB::transaction(function () use ($uploadId, $data) {
            return RadiologyAiReport::create([
                'radiology_upload_id' => $uploadId,
                'requested_by_user_id' => $data['requested_by_user_id'],
                'requested_by_specialty' => $data['requested_by_specialty'],
                'modality' => $data['modality'],
                'body_part' => $data['body_part'],
                'clinical_context' => $data['clinical_context'] ?? null,
                'report' => $data['report'],
                'triage' => $data['triage'] ?? null,
                'triage_level' => $data['triage_level'] ?? null,
                'ai_provider' => $data['ai_provider'],
                'ai_model' => $data['ai_model'],
                'ai_tokens_used' => $data['ai_tokens_used'],
                'ai_latency_ms' => $data['ai_latency_ms'],
                'status' => 'preliminary',
            ]);
        }, attempts: 3);
    }
}
