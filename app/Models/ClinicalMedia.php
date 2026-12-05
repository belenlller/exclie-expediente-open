<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ClinicalMedia extends Model
{
    protected $table = 'clinical_media';

    protected $fillable = [
        'patient_id',
        'consultation_id',
        'specialty_code',
        'media_type',
        'context',
        'body_region',
        'notes',
        'disk',
        'path',
        'mime_type',
        'size_bytes',
        'taken_at',
        'created_by_user_id',
    ];

    protected $casts = [
        'taken_at' => 'datetime',
        'size_bytes' => 'integer',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Get the full URL for the media file.
     */
    public function getUrlAttribute(): string
    {
        return Storage::disk($this->disk)->url($this->path);
    }
}
