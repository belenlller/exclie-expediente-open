<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Bitácora append-only de consentimientos del paciente (quién, cuándo, desde dónde, qué cambió). */
class PatientConsentEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['patient_id', 'purpose', 'status', 'previous_status', 'version', 'user_id', 'channel', 'ip', 'user_agent'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('La bitácora de consentimientos no se edita.'));
        static::deleting(fn () => throw new LogicException('La bitácora de consentimientos no se borra.'));
    }
}
