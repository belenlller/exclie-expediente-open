<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PatientAnthropometric extends Model
{
    use SoftDeletes;

    protected $table = 'patient_anthropometrics';

    protected $fillable = [
        'patient_id',
        'recorded_by_user_id',
        'recorded_at',
        'weight_kg',
        'height_cm',
        'bmi',
        'body_fat_pct',
        'waist_cm',
        'hip_cm',
        'neck_cm',
        'notes',
    ];

    protected $casts = [
        'recorded_at' => 'datetime',
        'weight_kg' => 'float',
        'height_cm' => 'float',
        'bmi' => 'float',
        'body_fat_pct' => 'float',
        'waist_cm' => 'float',
        'hip_cm' => 'float',
        'neck_cm' => 'float',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    /**
     * Auto-calc BMI if both weight and height are present and BMI wasn't given.
     */
    protected static function booted(): void
    {
        static::saving(function (PatientAnthropometric $m) {
            if ($m->bmi === null && $m->weight_kg && $m->height_cm) {
                $hM = $m->height_cm / 100;
                if ($hM > 0) {
                    $m->bmi = round($m->weight_kg / ($hM * $hM), 2);
                }
            }
        });
    }
}
