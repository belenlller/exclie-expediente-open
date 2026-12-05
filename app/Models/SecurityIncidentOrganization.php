<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Establecimiento afectado por una vulneración y cuántos de sus pacientes (solo la cuenta, nunca quiénes). No se borra:
 * si sale de la lista se marca removed_at y SecurityIncident::establishments() deja de mostrarlo.
 */
class SecurityIncidentOrganization extends Model
{
    protected $fillable = ['security_incident_id', 'organization_id', 'organization_name', 'affected_patients_count', 'removed_at'];

    protected $casts = ['affected_patients_count' => 'integer', 'removed_at' => 'datetime'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Los establecimientos de una vulneración no se borran: se marcan como quitados.'));
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(SecurityIncident::class, 'security_incident_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
