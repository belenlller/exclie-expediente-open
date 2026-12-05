<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiWallet extends Model
{
    protected $fillable = [
        'user_id',
        'balance',
        'grace_limit',
    ];

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:4',
            'grace_limit' => 'decimal:4',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(AiWalletTransaction::class);
    }

    /**
     * Verifica si el usuario tiene saldo suficiente (considerando grace_limit).
     */
    public function hasBalance(): bool
    {
        return $this->balance > $this->grace_limit;
    }
}
