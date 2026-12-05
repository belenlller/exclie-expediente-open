<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionnaireItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'subdomain_id',
        'number',
        'text',
        'scale',
        'help',
        'sort_order',
    ];

    protected $casts = [
        'number' => 'integer',
        'sort_order' => 'integer',
    ];

    public function subdomain(): BelongsTo
    {
        return $this->belongsTo(QuestionnaireSubdomain::class, 'subdomain_id');
    }
}
