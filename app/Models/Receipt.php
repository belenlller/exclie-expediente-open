<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Receipt extends Model
{
    protected $fillable = [
        'user_id',
        'patient_id',
        'consultation_id',
        'payment_id',
        'ai_recharge_id',
        'emitter_type',
        'folio',
        'total_amount',
        'payment_method',
        'notes',
        'issued_at',
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function aiRecharge(): BelongsTo
    {
        return $this->belongsTo(AiRecharge::class, 'ai_recharge_id');
    }

    protected $casts = [
        'total_amount' => 'decimal:2',
        'issued_at' => 'datetime',
    ];

    /**
     * Relación con el usuario (médico)
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relación con el paciente
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * Consulta de la que se generó el recibo (nullable)
     */
    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    /**
     * Relación con los items del recibo
     */
    public function items(): HasMany
    {
        return $this->hasMany(ReceiptItem::class);
    }

    /**
     * Generar el siguiente folio disponible para un médico
     */
    public static function generateNextFolio(int $userId, string $emitterType = 'doctor'): string
    {
        $prefix = $emitterType === 'exclie' ? 'EX' : 'RH';

        $lastReceipt = static::where('user_id', $userId)
            ->where('folio', 'like', $prefix.'-%')
            ->orderBy('id', 'desc')
            ->first();

        if (! $lastReceipt) {
            return $prefix.'-0001';
        }

        $lastNumber = (int) substr($lastReceipt->folio, 3);
        $nextNumber = $lastNumber + 1;

        return $prefix.'-'.str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Scope para filtrar recibos por usuario
     */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope para filtrar por paciente
     */
    public function scopeForPatient($query, int $patientId)
    {
        return $query->where('patient_id', $patientId);
    }
}
