<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'patient_id',
        'tax_id',
        'legal_name',
        'tax_regimen',
        'zip_code',
        'email',
        'address',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
