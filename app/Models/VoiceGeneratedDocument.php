<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VoiceGeneratedDocument extends Model
{
    use HasFactory;

    protected $fillable = [
        'voice_session_id',
        'document_type',
        'content',
        'original_ai_content',
        'was_edited_by_doctor',
        'signed_by_doctor',
        'signed_at',
        'pdf_gcs_uri',
    ];

    protected $casts = [
        'content' => 'array',
        'original_ai_content' => 'array',
        'was_edited_by_doctor' => 'boolean',
        'signed_by_doctor' => 'boolean',
        'signed_at' => 'datetime',
    ];

    public function voiceSession(): BelongsTo
    {
        return $this->belongsTo(VoiceDictationSession::class, 'voice_session_id');
    }
}
