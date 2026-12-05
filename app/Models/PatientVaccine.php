<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Vacuna registrada por el paciente (capa reportada, multi-país). */
class PatientVaccine extends Model
{
    protected $guarded = [];

    protected $casts = ['applied_on' => 'date', 'is_covid' => 'boolean', 'validated_at' => 'datetime'];

    /**
     * Quién puede borrarla desde el portal o la app: solo quien la registró (user_id) y solo mientras el médico
     * no la haya validado. Una dosis validada ya es parte del expediente.
     */
    public function isDeletableBy(?User $user): bool
    {
        return $user !== null
            && $this->validated_at === null
            && $this->user_id !== null
            && (int) $this->user_id === (int) $user->id;
    }
}
