<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConsultationSurgicalNote extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'consultation_id',
        'surgeon',
        'anesthesiologist',
        'assistants',
        'diagnosis_pre_op',
        'diagnosis_post_op',
        'surgery_time',
        'findings',
        'procedure_description',
    ];

    protected $casts = [
        'surgery_time' => 'integer',
    ];

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }
}
