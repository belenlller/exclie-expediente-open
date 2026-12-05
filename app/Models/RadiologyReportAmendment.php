<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RadiologyReportAmendment extends Model
{
    use HasFactory;

    protected $fillable = [
        'radiology_report_id',
        'amended_by_user_id',
        'reason',
        'previous_findings',
        'new_findings',
        'previous_impression',
        'new_impression',
    ];

    // --- Relationships ---

    public function report(): BelongsTo
    {
        return $this->belongsTo(RadiologyReport::class, 'radiology_report_id');
    }

    public function amendedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'amended_by_user_id');
    }
}
