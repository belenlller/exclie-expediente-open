<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MxPostalCode extends Model
{
    use HasFactory;

    protected $table = 'mx_postal_codes';

    protected $fillable = [
        'postal_code',
        'state_id',
        'municipality_id',
        'settlement',
        'settlement_type',
        'city',
        'zone_type',
    ];

    public function state(): BelongsTo
    {
        return $this->belongsTo(MxState::class, 'state_id');
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(MxMunicipality::class, 'municipality_id');
    }
}
