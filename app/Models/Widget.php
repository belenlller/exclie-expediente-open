<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @deprecated TODO: Implementar dashboard configurable en v1.1
 */
class Widget extends Model
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'dashboard_id',
        'type',
        'name',
        'status',
        'position',
        'ui_options',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function dashboard(): BelongsTo
    {
        return $this->belongsTo(Dashboard::class);
    }

    public function configs(): HasMany
    {
        return $this->hasMany(WidgetConfig::class);
    }
}
