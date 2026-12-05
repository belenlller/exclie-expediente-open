<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserCustomization extends Model
{
    protected $fillable = [
        'user_id',
        'hidden_modules',
        'custom_texts',
        'ux_overrides',
        'admin_notes',
        'customized_by',
    ];

    protected $casts = [
        'hidden_modules' => 'array',
        'custom_texts' => 'array',
        'ux_overrides' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function customizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customized_by');
    }
}
