<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConsultationStudyOrder extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'consultation_id',
        'study_name',
        'instructions',
        'type',
    ];

    /**
     * Get the consultation that owns the study order.
     */
    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }
}
