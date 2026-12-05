<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MxState extends Model
{
    use HasFactory;

    protected $table = 'mx_states';

    protected $fillable = [
        'inegi_code',
        'name',
        'curp_code',
    ];

    public function municipalities(): HasMany
    {
        return $this->hasMany(MxMunicipality::class, 'state_id');
    }
}
