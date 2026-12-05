<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @deprecated TODO: Implementar dashboard configurable en v1.1
 */
class WidgetConfig extends Model
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'widget_id',
        'version',
        'config',
        'created_by_user_id',
    ];

    public function widget(): BelongsTo
    {
        return $this->belongsTo(Widget::class);
    }
}
