<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiRechargePackage extends Model
{
    protected $fillable = [
        'slug',
        'name',
        'description',
        'credits',
        'price_mxn',
        'discount_percent',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'credits' => 'decimal:4',
        'price_mxn' => 'decimal:2',
        'discount_percent' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }
}
