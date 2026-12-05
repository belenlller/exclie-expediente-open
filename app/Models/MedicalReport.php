<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicalReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'consultation_id',
        'template_id',
        'external_data',
        'generated_at',
    ];

    protected $casts = [
        'external_data' => 'array',
        'generated_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Consultation>
     */
    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    /**
     * @return BelongsTo<PrescriptionTemplate>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(PrescriptionTemplate::class, 'template_id');
    }
}
