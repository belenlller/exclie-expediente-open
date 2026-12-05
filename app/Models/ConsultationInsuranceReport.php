<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultationInsuranceReport extends Model
{
    protected $fillable = [
        'consultation_id',
        'user_id',
        'aseguradora_key',
        'aseguradora_name',
        'pdf_path',
        'pdf_filename',
        'fields_total',
        'fields_filled',
        'ai_model',
        'input_tokens',
        'output_tokens',
        'meta',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
