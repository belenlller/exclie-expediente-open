<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PatientShare extends Model
{
    use HasFactory;

    /**
     * Categorías de información que se pueden compartir.
     */
    const CATEGORY_DIAGNOSES = 'diagnoses';

    const CATEGORY_STUDIES = 'studies';

    const CATEGORY_PRESCRIPTIONS = 'prescriptions';

    const CATEGORY_ANTECEDENTS = 'antecedents';

    const CATEGORY_STUDY_LINKS = 'study_links';

    const CATEGORY_ORDERS = 'orders';

    const ALL_CATEGORIES = [
        self::CATEGORY_DIAGNOSES,
        self::CATEGORY_STUDIES,
        self::CATEGORY_PRESCRIPTIONS,
        self::CATEGORY_ANTECEDENTS,
        self::CATEGORY_STUDY_LINKS,
        self::CATEGORY_ORDERS,
    ];

    const CATEGORY_LABELS = [
        self::CATEGORY_DIAGNOSES => 'Diagnósticos',
        self::CATEGORY_STUDIES => 'Estudios y Resultados',
        self::CATEGORY_PRESCRIPTIONS => 'Recetas',
        self::CATEGORY_ANTECEDENTS => 'Antecedentes Médicos',
        self::CATEGORY_STUDY_LINKS => 'Enlaces de Estudios',
        self::CATEGORY_ORDERS => 'Solicitudes de Laboratorio/Radiología',
    ];

    /** Vigencia por omisión y máxima de un acceso compartido (P1-1, 2026-11-02). Ya no hay accesos permanentes. */
    public const DEFAULT_EXPIRES_DAYS = 30;

    public const MAX_EXPIRES_DAYS = 180;

    protected $fillable = [
        'patient_id',
        'patient_user_id',
        'doctor_id',
        'share_token',
        'doctor_email',
        'doctor_name',
        'doctor_phone',
        'status',
        'shared_categories',
        'message',
        'accepted_at',
        'expires_at',
        'revoked_at',
    ];

    protected $casts = [
        'shared_categories' => 'array',
        'accepted_at' => 'datetime',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    /**
     * Generate a unique share token.
     */
    public static function generateToken(): string
    {
        return hash('sha256', Str::random(32).time().uniqid());
    }

    /**
     * Boot the model.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function ($share) {
            if (empty($share->share_token)) {
                $share->share_token = self::generateToken();
            }
        });
    }

    /**
     * Get the patient.
     */
    public function patient(): BelongsTo
    {
        // El acceso compartido ES la autorización: el médico invitado no está en doctor_patient, así que el scope
        // global lo dejaba en null y la vista compartida respondía 500 (corregido 2026-11-02).
        return $this->belongsTo(Patient::class)->withoutGlobalScope(\App\Models\Scopes\DoctorPatientScope::class);
    }

    /**
     * Get the patient's user account.
     */
    public function patientUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_user_id');
    }

    /**
     * Get the doctor who has access.
     */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }

    // ============================================
    // STATUS CHECKS
    // ============================================

    /**
     * Check if the share is pending.
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * Check if the share is active.
     */
    public function isActive(): bool
    {
        if ($this->status !== 'active') {
            return false;
        }

        // Check expiration
        if ($this->expires_at && $this->expires_at->isPast()) {
            return false;
        }

        return true;
    }

    /**
     * Check if the share is revoked.
     */
    public function isRevoked(): bool
    {
        return $this->status === 'revoked';
    }

    /**
     * Check if the share is expired.
     */
    public function isExpired(): bool
    {
        if ($this->status === 'expired') {
            return true;
        }

        if ($this->expires_at && $this->expires_at->isPast()) {
            return true;
        }

        return false;
    }

    // ============================================
    // CATEGORY CHECKS
    // ============================================

    /**
     * Check if a category is shared.
     */
    public function hasCategory(string $category): bool
    {
        return in_array($category, $this->shared_categories ?? []);
    }

    /**
     * Check if diagnoses are shared.
     */
    public function sharesDiagnoses(): bool
    {
        return $this->hasCategory(self::CATEGORY_DIAGNOSES);
    }

    /**
     * Check if studies are shared.
     */
    public function sharesStudies(): bool
    {
        return $this->hasCategory(self::CATEGORY_STUDIES);
    }

    /**
     * Check if prescriptions are shared.
     */
    public function sharesPrescriptions(): bool
    {
        return $this->hasCategory(self::CATEGORY_PRESCRIPTIONS);
    }

    /**
     * Check if antecedents are shared.
     */
    public function sharesAntecedents(): bool
    {
        return $this->hasCategory(self::CATEGORY_ANTECEDENTS);
    }

    /**
     * Check if study links are shared.
     */
    public function sharesStudyLinks(): bool
    {
        return $this->hasCategory(self::CATEGORY_STUDY_LINKS);
    }

    /**
     * Check if orders are shared.
     */
    public function sharesOrders(): bool
    {
        return $this->hasCategory(self::CATEGORY_ORDERS);
    }

    // ============================================
    // ACTIONS
    // ============================================

    /**
     * Accept the share (when doctor clicks the link).
     */
    /**
     * ¿El correo de quien abre el enlace coincide con el del médico invitado?
     * Si el paciente no escribió correo (enlace enviado por WhatsApp), cualquier médico con el enlace puede aceptarlo.
     */
    public function invitedEmailMatches(?string $email): bool
    {
        if (blank($this->doctor_email)) {
            return true;
        }

        return mb_strtolower(trim((string) $email)) === mb_strtolower(trim((string) $this->doctor_email));
    }

    public function accept(int $doctorId): void
    {
        $this->update([
            'doctor_id' => $doctorId,
            'status' => 'active',
            'accepted_at' => now(),
        ]);
    }

    /**
     * Revoke the share.
     */
    public function revoke(): void
    {
        $this->update([
            'status' => 'revoked',
            'revoked_at' => now(),
        ]);
    }

    /**
     * Mark as expired.
     */
    public function markAsExpired(): void
    {
        $this->update(['status' => 'expired']);
    }

    // ============================================
    // URLS
    // ============================================

    /**
     * Get the share URL for the doctor to access.
     */
    public function getShareUrl(): string
    {
        return route('patient-share.access', ['token' => $this->share_token]);
    }

    /**
     * Get WhatsApp share URL.
     */
    public function getWhatsAppUrl(): string
    {
        $message = $this->getShareMessage();
        $url = $this->getShareUrl();

        $fullMessage = urlencode($message."\n\n".$url);

        return "https://wa.me/?text={$fullMessage}";
    }

    /**
     * Get WhatsApp URL for a specific phone number.
     */
    public function getWhatsAppUrlForPhone(string $phone): string
    {
        $message = $this->getShareMessage();
        $url = $this->getShareUrl();

        // Limpiar el número de teléfono
        $phone = preg_replace('/[^0-9]/', '', $phone);

        $fullMessage = urlencode($message."\n\n".$url);

        return "https://wa.me/{$phone}?text={$fullMessage}";
    }

    /**
     * Get the share message.
     */
    public function getShareMessage(): string
    {
        $patientName = $this->patient->first_name ?? 'Un paciente';

        if ($this->message) {
            return "¡Hola! {$patientName} quiere compartir su información médica contigo.\n\n\"{$this->message}\"";
        }

        $categories = $this->getSharedCategoriesLabels();
        $categoriesList = implode(', ', $categories);

        return "¡Hola! {$patientName} quiere compartir contigo la siguiente información médica: {$categoriesList}.\n\nAccede al enlace para ver los detalles.";
    }

    /**
     * Get shared categories as labels.
     */
    public function getSharedCategoriesLabels(): array
    {
        $labels = [];
        foreach ($this->shared_categories ?? [] as $category) {
            if (isset(self::CATEGORY_LABELS[$category])) {
                $labels[] = self::CATEGORY_LABELS[$category];
            }
        }

        return $labels;
    }

    // ============================================
    // SCOPES
    // ============================================

    /**
     * Scope for pending shares.
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope for active shares.
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });
    }

    /**
     * Scope for shares by patient.
     */
    public function scopeByPatient($query, int $patientId)
    {
        return $query->where('patient_id', $patientId);
    }

    /**
     * Scope for shares to a doctor.
     */
    public function scopeToDoctor($query, int $doctorId)
    {
        return $query->where('doctor_id', $doctorId);
    }

    /**
     * Scope for shares to a doctor email (for pending invitations).
     */
    public function scopeToDoctorEmail($query, string $email)
    {
        return $query->where('doctor_email', $email);
    }
}
