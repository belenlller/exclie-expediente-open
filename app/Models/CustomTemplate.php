<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomTemplate extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'medical_client_id',
        'requested_by',
        'title',
        'description',
        'type',
        'status',
        'priority',
        'due_date',
        'delivered_at',
        'assigned_to',
        'admin_notes',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'delivered_at' => 'datetime',
        ];
    }

    public function medicalClient(): BelongsTo
    {
        return $this->belongsTo(MedicalClient::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TemplateAttachment::class);
    }
}
