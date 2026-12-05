<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Definición data-driven de un instrumento de cuestionario clínico (catálogo).
 *
 * Frontera de licencia: solo se persiste y calcula puntaje BRUTO por subdominio.
 */
class QuestionnaireInstrument extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'short_name',
        'version',
        'form',
        'language',
        'source',
        'license_boundary',
        'basal_pre_start_value',
        'basal_pre_start_pending_validation',
        'ceiling_consecutive_zeros',
        'metadata',
        'is_active',
    ];

    protected $casts = [
        'basal_pre_start_value' => 'integer',
        'basal_pre_start_pending_validation' => 'boolean',
        'ceiling_consecutive_zeros' => 'integer',
        'metadata' => 'array',
        'is_active' => 'boolean',
    ];

    public function subdomains(): HasMany
    {
        return $this->hasMany(QuestionnaireSubdomain::class, 'instrument_id')
            ->orderBy('sort_order');
    }
}
