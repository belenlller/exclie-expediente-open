<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Invitation extends Model
{
    use HasFactory;

    protected $fillable = [
        'inviter_id',
        'invited_user_id',
        'token',
        'email',
        'phone',
        'status',
        'accepted_at',
        'expires_at',
        'message',
        'role_assigned',
        'temporary_password',
    ];

    protected $casts = [
        'accepted_at' => 'datetime',
        'expires_at' => 'datetime',
        'temporary_password' => 'encrypted',
    ];

    /**
     * Generate a unique token for the invitation.
     */
    public static function generateToken(): string
    {
        return hash('sha256', Str::random(32).time().uniqid());
    }

    /**
     * Generate a temporary password for invited users.
     */
    public static function generateTemporaryPassword(int $length = 12): string
    {
        $length = max(8, $length);
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        $maxIndex = strlen($alphabet) - 1;
        $password = '';

        for ($i = 0; $i < $length; $i++) {
            $password .= $alphabet[random_int(0, $maxIndex)];
        }

        return $password;
    }

    /**
     * Default invitation template shown in the UI.
     */
    public static function defaultInvitationMessageTemplate(?string $inviterName = null): string
    {
        $inviterName = trim((string) $inviterName);
        $signature = $inviterName !== '' ? "\n\nAtentamente,\n{$inviterName}" : '';

        return 'Te escribo para invitarte a probar Exclie, una plataforma que he desarrollado específicamente para optimizar el manejo de expedientes clínicos y la administración de la consulta.'
            ."\n\n"
            .'El objetivo es que pases menos tiempo en el teclado y más con tus pacientes.'
            ."\n\n"
            .'Puedes acceder y conocer la herramienta aquí:'
            .$signature;
    }

    /**
     * Boot the model.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function ($invitation) {
            if (empty($invitation->token)) {
                $invitation->token = self::generateToken();
            }
            if (empty($invitation->expires_at)) {
                $invitation->expires_at = now()->addDays(7); // Expira en 7 días
            }
        });
    }

    /**
     * Get the user who sent the invitation.
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inviter_id');
    }

    /**
     * Get the user who accepted the invitation.
     */
    public function invitedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_user_id');
    }

    /**
     * Check if the invitation is pending.
     */
    public function isPending(): bool
    {
        return $this->status === 'pending' && $this->expires_at->isFuture();
    }

    /**
     * Check if the invitation is expired.
     */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast() || $this->status === 'expired';
    }

    /**
     * Check if the invitation has been accepted.
     */
    public function isAccepted(): bool
    {
        return $this->status === 'accepted';
    }

    /**
     * Mark the invitation as accepted.
     */
    public function markAsAccepted(int $userId): void
    {
        $this->update([
            'status' => 'accepted',
            'invited_user_id' => $userId,
            'accepted_at' => now(),
        ]);
    }

    /**
     * Mark the invitation as expired.
     */
    public function markAsExpired(): void
    {
        $this->update(['status' => 'expired']);
    }

    /**
     * Get the registration URL for this invitation.
     */
    public function getRegistrationUrl(): string
    {
        return route('invitations.register', ['token' => $this->token]);
    }

    /**
     * Direct login URL for invited users.
     */
    public function getLoginUrl(): string
    {
        return route('login');
    }

    /**
     * Get the WhatsApp share URL.
     */
    public function getWhatsAppUrl(): string
    {
        $message = $this->getShareMessage();
        $url = $this->getRegistrationUrl();

        $fullMessage = urlencode($message."\n\n".$url);

        return "https://wa.me/?text={$fullMessage}";
    }

    /**
     * Get WhatsApp URL for a specific phone number.
     */
    public function getWhatsAppUrlForPhone(string $phone): string
    {
        $message = $this->getShareMessage();
        $url = $this->getLoginUrl();

        // Limpiar el número de teléfono
        $phone = self::sanitizePhoneForWhatsApp($phone);

        $fullMessage = urlencode($message."\n\n".$url);

        if ($phone === '') {
            return "https://wa.me/?text={$fullMessage}";
        }

        return "https://wa.me/{$phone}?text={$fullMessage}";
    }

    /**
     * Get the share message.
     */
    /**
     * Safely access temporary_password, catching decryption errors from key rotation.
     */
    public function safeTemporaryPassword(): ?string
    {
        try {
            return $this->temporary_password;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function getShareMessage(): string
    {
        $inviterName = $this->inviter?->name ?? 'Un médico';
        $baseMessage = trim((string) $this->message);
        if ($baseMessage === '') {
            $baseMessage = self::defaultInvitationMessageTemplate($inviterName);
        }

        $lines = [
            'Hola,',
            '',
            $baseMessage,
            '',
            'Acceso inmediato a Exclie:',
            '- URL: '.$this->getLoginUrl(),
            '- Usuario: '.($this->email ?: 'correo con el que recibiste la invitación'),
        ];

        $tempPwd = null;
        try {
            $tempPwd = $this->temporary_password;
        } catch (\Throwable $e) {
            $tempPwd = null;
        }
        if (! empty($tempPwd)) {
            $lines[] = '- Contraseña temporal: '.$tempPwd;
        }

        $lines[] = '';
        $lines[] = 'Si no usas Gmail, no hay problema: puedes iniciar sesión con tu correo y la contraseña temporal.';
        $lines[] = 'También puedes completar tu invitación en: '.$this->getRegistrationUrl();

        return implode("\n", $lines);
    }

    /**
     * Normalize phone numbers for wa.me links.
     */
    public static function sanitizePhoneForWhatsApp(?string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $phone);
        if ($digits === null || $digits === '') {
            return '';
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if (strlen($digits) === 10) {
            // Default to Mexico for local 10-digit numbers.
            $digits = '52'.$digits;
        }

        return $digits;
    }

    /**
     * Get the email subject.
     */
    public function getEmailSubject(): string
    {
        $inviterName = $this->inviter?->name ?? 'Un médico';

        return "{$inviterName} te invita a unirte a Exclie";
    }

    /**
     * Scope for pending invitations.
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending')
            ->where('expires_at', '>', now());
    }

    /**
     * Scope for expired invitations.
     */
    public function scopeExpired($query)
    {
        return $query->where(function ($q) {
            $q->where('status', 'expired')
                ->orWhere('expires_at', '<=', now());
        });
    }

    /**
     * Scope for invitations by inviter.
     */
    public function scopeByInviter($query, int $inviterId)
    {
        return $query->where('inviter_id', $inviterId);
    }
}
