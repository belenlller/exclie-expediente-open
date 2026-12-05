<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MxMunicipality extends Model
{
    use HasFactory;

    protected $table = 'mx_municipalities';

    protected $fillable = [
        'state_id',
        'inegi_code',
        'name',
    ];

    public function state(): BelongsTo
    {
        return $this->belongsTo(MxState::class, 'state_id');
    }

    public function postalCodes(): HasMany
    {
        return $this->hasMany(MxPostalCode::class, 'municipality_id');
    }
}
