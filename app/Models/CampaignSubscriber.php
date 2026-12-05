<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CampaignSubscriber extends Model
{
    protected $fillable = [
        'name',
        'email',
        'type',
        'subscribed_at',
    ];

    protected function casts(): array
    {
        return [
            'subscribed_at' => 'datetime',
        ];
    }
}
