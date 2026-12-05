<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConsultationVaccine extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'consultation_id',
        'vaccine_name',
        'dose_type',
        'application_date',
        'notes',
        'lot_number',
        'expiry_date',
        'manufacturer',
        'vaccine_code',
    ];

    protected $casts = [
        'application_date' => 'date',
        'expiry_date' => 'date',
    ];

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }
}
