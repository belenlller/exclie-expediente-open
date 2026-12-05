<?php

namespace App\Models;

use App\Models\Concerns\HasDoctorPatientScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PatientAntecedent extends Model
{
    use HasDoctorPatientScope;
    use HasFactory;
    use SoftDeletes;

    /** Dato capturado por el propio paciente en su cuestionario de entrada. */
    public const SOURCE_PATIENT_INTAKE = 'patient_intake';

    protected $table = 'patient_antecedents';

    protected $fillable = [
        'organization_id',
        'patient_id',
        'antecedent_type',
        'description',
        'is_denied',
        'since_date',
        'since_text',
        'created_by_user_id',
        // Procedencia: 'patient_intake' = capturado por el paciente; NULL = personal clínico
        'source',
        // Gynecological fields (original 6)
        'fur',
        'menarca',
        'gestas',
        'partos',
        'cesareas',
        'abortos',
        // Gynecological fields (19 nuevos)
        'ivsa',
        'mpf',
        'ciclos_regulares',
        'duracion_ciclo',
        'dias_sangrado',
        'ritmo',
        'dismenorrea',
        'lui',
        'embarazos_ectopicos',
        'fup',
        'fuc',
        'causa_cesarea',
        'fua',
        'lactancia',
        'tiempo_lactancia',
        'pap_fecha',
        'pap_resultado',
        'mamografia_fecha',
        'mamografia_resultado',
        'notas_ginecologicas',
    ];

    protected $casts = [
        'is_denied' => 'boolean',
        'since_date' => 'date',
        'fur' => 'date',
        'menarca' => 'integer',
        'gestas' => 'integer',
        'partos' => 'integer',
        'cesareas' => 'integer',
        'abortos' => 'integer',
        // Nuevos casts
        'ivsa' => 'integer',
        'ciclos_regulares' => 'boolean',
        'duracion_ciclo' => 'integer',
        'dias_sangrado' => 'integer',
        'embarazos_ectopicos' => 'integer',
        'fup' => 'date',
        'fuc' => 'date',
        'fua' => 'date',
        'lactancia' => 'boolean',
        'pap_fecha' => 'date',
        'mamografia_fecha' => 'date',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
