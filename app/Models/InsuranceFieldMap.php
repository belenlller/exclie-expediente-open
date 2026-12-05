<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InsuranceFieldMap extends Model
{
    use HasFactory;

    protected $fillable = [
        'insurance_template_id',
        'pdf_field_name',
        'field_type',
        'page',
        'position',
        'clinical_field',
        'format_rule',
        'transform',
        'default_value',
        'tooltip',
        'is_verified',
        'notes',
    ];

    protected $casts = [
        'position' => 'array',
        'is_verified' => 'boolean',
        'page' => 'integer',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(InsuranceTemplate::class, 'insurance_template_id');
    }
}
