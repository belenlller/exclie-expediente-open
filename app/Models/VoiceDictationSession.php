<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class VoiceDictationSession extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'session_uuid',
        'consultation_id',
        'patient_id',
        'doctor_user_id',
        'audio_gcs_uri',
        'audio_duration_seconds',
        'audio_mime_type',
        'transcription_raw',
        'transcription_corrected',
        'ai_provider',
        'ai_model',
        'ai_tokens_used',
        'ai_latency_ms',
        'ai_alerts',
        'ai_confidence',
        'status',
        'error_message',
    ];

    protected $casts = [
        'ai_alerts' => 'array',
        'ai_confidence' => 'decimal:2',
        'audio_duration_seconds' => 'integer',
        'ai_tokens_used' => 'integer',
        'ai_latency_ms' => 'integer',
    ];

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_user_id');
    }

    public function generatedDocuments(): HasMany
    {
        return $this->hasMany(VoiceGeneratedDocument::class, 'voice_session_id');
    }

    public function getRouteKeyName(): string
    {
        return 'session_uuid';
    }
}
