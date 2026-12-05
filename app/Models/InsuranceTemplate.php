<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InsuranceTemplate extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'pdf_filename',
        'render_method',
        'total_fields',
        'mapped_fields',
        'verified_fields',
        'is_active',
        'verified_at',
        'notes',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'verified_at' => 'datetime',
        'total_fields' => 'integer',
        'mapped_fields' => 'integer',
        'verified_fields' => 'integer',
    ];

    public function fieldMaps(): HasMany
    {
        return $this->hasMany(InsuranceFieldMap::class);
    }

    public function recalculateCounts(): void
    {
        $this->total_fields = $this->fieldMaps()->count();
        $this->mapped_fields = $this->fieldMaps()->whereNotNull('clinical_field')->count();
        $this->verified_fields = $this->fieldMaps()->where('is_verified', true)->count();
        $this->save();
    }
}
