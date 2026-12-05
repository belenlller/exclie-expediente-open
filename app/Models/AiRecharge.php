<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiRecharge extends Model
{
    protected $fillable = [
        'user_id',
        'ai_recharge_package_id',
        'credits',
        'amount_usd',
        'amount_mxn',
        'payment_method',
        'payment_reference',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'credits' => 'decimal:4',
            'amount_usd' => 'decimal:4',
            'amount_mxn' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(AiRechargePackage::class, 'ai_recharge_package_id');
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }
}
