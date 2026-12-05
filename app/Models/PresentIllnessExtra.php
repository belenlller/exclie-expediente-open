<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PresentIllnessExtra extends Model
{
    use HasFactory;

    protected $table = 'present_illness_extras';

    protected $fillable = [
        'present_illness_id',
        'details',
    ];

    public function presentIllness(): BelongsTo
    {
        return $this->belongsTo(PresentIllness::class, 'present_illness_id');
    }
}
