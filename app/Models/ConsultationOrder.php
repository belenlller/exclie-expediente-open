<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConsultationOrder extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'consultation_id',
        'type',
        'content',
        'notes',
    ];

    /**
     * Get the consultation that owns the order.
     */
    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }
}
