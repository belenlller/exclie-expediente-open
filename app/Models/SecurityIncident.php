<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Vulneración de seguridad de datos personales (LFPDPPP 2025, art. 19). Solo Super Admin la ve y la cambia
 * (SecurityIncidentPolicy). Guarda cuentas y categorías, nunca datos de una persona ni datos clínicos. No se borra:
 * cada cambio queda en security_incident_events. Cada instalación define su procedimiento ante vulneraciones.
 */
class SecurityIncident extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_CONTAINED = 'contained';

    public const STATUS_NOTIFYING = 'notifying';

    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [
        self::STATUS_OPEN => 'Abierta: en análisis',
        self::STATUS_CONTAINED => 'Contenida',
        self::STATUS_NOTIFYING => 'Avisando a titulares',
        self::STATUS_CLOSED => 'Cerrada',
    ];

    public const TYPES = [
        'unauthorized_access' => 'Acceso o uso no autorizado',
        'unauthorized_copy' => 'Copia o extracción no autorizada',
        'disclosure' => 'Envío o publicación por error',
        'loss_theft' => 'Pérdida o robo de equipo, archivo o respaldo',
        'alteration' => 'Alteración o borrado no autorizado',
        'malware' => 'Programa malicioso o secuestro de datos',
        'unavailability' => 'Falta de disponibilidad prolongada',
        'other' => 'Otro',
    ];

    /** Categorías de datos. `holder` es como se le dice al titular en el aviso; `sensitive`, datos sensibles. */
    public const DATA_CATEGORIES = [
        'identification' => ['label' => 'Identificación', 'holder' => 'datos de identificación (nombre, fecha de nacimiento, CURP)', 'sensitive' => false],
        'contact' => ['label' => 'Contacto', 'holder' => 'datos de contacto (teléfono, correo o domicilio)', 'sensitive' => false],
        'health' => ['label' => 'Salud (expediente)', 'holder' => 'datos de salud de tu expediente (consultas, diagnósticos, recetas o notas)', 'sensitive' => true],
        'studies' => ['label' => 'Estudios e imágenes', 'holder' => 'resultados de estudios, imágenes o fotografías clínicas', 'sensitive' => true],
        'credentials' => ['label' => 'Contraseñas y accesos', 'holder' => 'datos de acceso a tu cuenta (correo de inicio de sesión o contraseña cifrada)', 'sensitive' => false],
        'signature' => ['label' => 'Firma electrónica', 'holder' => 'certificados o llaves de firma electrónica', 'sensitive' => false],
        'financial' => ['label' => 'Pago y facturación', 'holder' => 'datos de pago o de facturación', 'sensitive' => false],
        'staff' => ['label' => 'Datos del personal', 'holder' => 'datos del personal de salud (cédula, cuenta y datos de contacto)', 'sensitive' => false],
        'other' => ['label' => 'Otros', 'holder' => 'otros datos personales', 'sensitive' => false],
    ];

    /** Lo que se pondera para decidir si «afecta de forma significativa» (procedimiento, paso 3). */
    public const SIGNIFICANCE_FACTORS = [
        'sensitive_data' => 'Hay datos de salud u otros datos sensibles',
        'identity_fraud' => 'Los datos permiten suplantar a la persona o cometer un fraude',
        'financial' => 'Puede haber daño económico (pagos, facturación, cobros)',
        'reputation' => 'Puede dañar su honor, su vida privada o su trato con otros',
        'confirmed_access' => 'Hay evidencia de que un tercero vio, copió o se llevó los datos',
        'not_recovered' => 'Los datos no se recuperaron o no se sabe dónde están',
        'unencrypted' => 'Los datos no estaban cifrados o la llave también se expuso',
        'many_holders' => 'Afecta a muchas personas o a varios establecimientos',
    ];

    public const SIGNIFICANCE = [
        'pending' => 'Por decidir',
        'yes' => 'Sí afecta de forma significativa',
        'no' => 'No afecta de forma significativa',
    ];

    /** Campos que se pueden editar y que la bitácora registra campo por campo. */
    public const EDITABLE = [
        'title', 'type', 'detected_at', 'occurred_at', 'description', 'data_categories', 'affected_staff_count',
        'counts_are_estimates', 'containment_measures', 'holder_summary', 'holder_recommendations', 'post_review',
    ];

    protected $fillable = [
        'uuid', 'folio', 'title', 'type', 'status', 'detected_at', 'occurred_at', 'description', 'data_categories',
        'affected_staff_count', 'counts_are_estimates', 'containment_measures', 'holder_summary', 'holder_recommendations',
        'significance', 'significance_factors', 'significance_reason', 'significance_decided_at', 'significance_decided_by',
        'post_review', 'closed_at', 'created_by_user_id',
    ];

    protected $casts = [
        'detected_at' => 'datetime',
        'occurred_at' => 'datetime',
        'data_categories' => 'array',
        'significance_factors' => 'array',
        'counts_are_estimates' => 'boolean',
        'affected_staff_count' => 'integer',
        'significance_decided_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Las vulneraciones no se borran: se cierran y su bitácora se conserva.'));
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function establishments(): HasMany
    {
        return $this->hasMany(SecurityIncidentOrganization::class)->whereNull('removed_at')->orderBy('organization_name');
    }

    public function events(): HasMany
    {
        return $this->hasMany(SecurityIncidentEvent::class)->orderBy('id');
    }

    public function notices(): HasMany
    {
        return $this->hasMany(SecurityIncidentNotice::class)->orderBy('id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function affectedPatientsTotal(): ?int
    {
        $counts = $this->establishments->pluck('affected_patients_count')->filter(fn ($c) => $c !== null);

        return $counts->isEmpty() ? null : (int) $counts->sum();
    }
}
