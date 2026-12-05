<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuestionnaireSubdomain extends Model
{
    use HasFactory;

    protected $fillable = [
        'instrument_id',
        'domain_code',
        'domain_name',
        'code',
        'name',
        'label',
        'kind',
        'item_count',
        'sort_order',
        'start_points',
        'is_problem_behavior',
        'separate_index',
        'reverse_meaning',
        'excluded_from_abc',
        'scale_default',
    ];

    protected $casts = [
        'item_count' => 'integer',
        'sort_order' => 'integer',
        'start_points' => 'array',
        'is_problem_behavior' => 'boolean',
        'separate_index' => 'boolean',
        'reverse_meaning' => 'boolean',
        'excluded_from_abc' => 'boolean',
    ];

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(QuestionnaireInstrument::class, 'instrument_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuestionnaireItem::class, 'subdomain_id')
            ->orderBy('number');
    }

    public function scopeAdaptive(Builder $query): Builder
    {
        return $query->where('kind', 'adaptive');
    }

    public function scopeProblemBehavior(Builder $query): Builder
    {
        return $query->where('kind', 'problem_behavior');
    }
}
