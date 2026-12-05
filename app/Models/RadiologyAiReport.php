<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class RadiologyAiReport extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'radiology_upload_id',
        'requested_by_user_id',
        'requested_by_specialty',
        'modality',
        'body_part',
        'clinical_context',
        'report',
        'triage',
        'triage_level',
        'ai_provider',
        'ai_model',
        'ai_tokens_used',
        'ai_latency_ms',
        'status',
        'reviewed_by_user_id',
        'reviewed_at',
    ];

    protected $casts = [
        'report' => 'array',
        'triage' => 'array',
        'reviewed_at' => 'datetime',
        'ai_tokens_used' => 'integer',
        'ai_latency_ms' => 'integer',
    ];

    public function upload(): BelongsTo
    {
        return $this->belongsTo(RadiologyUpload::class, 'radiology_upload_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }
}
