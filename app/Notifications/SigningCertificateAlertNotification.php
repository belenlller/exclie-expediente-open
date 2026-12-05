<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Avisos sobre la e.firma en custodia: revocada, bloqueada por OCSP sin respuesta, rehabilitada o por vencer. */
class SigningCertificateAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const REVOKED = 'revoked';

    public const BLOCKED_UNKNOWN = 'blocked_unknown';

    public const RESTORED = 'restored';

    public const EXPIRING = 'expiring';

    public function __construct(
        public readonly string $kind,
        public readonly string $serial,
        public readonly string $validTo,
        public readonly ?int $days = null,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting('Hola');

        return match ($this->kind) {
            self::REVOKED => $mail->subject('Tu e.firma fue revocada: ya no puedes firmar en Exclie')
                ->line("El SAT reporta como revocado tu certificado de e.firma {$this->serial}. Lo bloqueamos para que no se firme nada más con él.")
                ->line('Los documentos que ya firmaste siguen siendo verificables. Para seguir firmando, tramita una e.firma nueva en el SAT y súbela en Ajustes → e.firma.')
                ->action('Ir a mi e.firma', route('v2.settings.efirma')),
            self::BLOCKED_UNKNOWN => $mail->subject('Pausamos tu e.firma: el SAT no confirma su vigencia')
                ->line("Desde hace más de ".config('signing.ocsp_unknown_grace_hours')." horas el servicio de revocación del SAT (OCSP) no confirma que tu certificado {$this->serial} siga vigente.")
                ->line('Por seguridad pausamos la firma. Se reactiva sola en cuanto el SAT responda; no tienes que hacer nada. Mientras tanto puedes imprimir sin firma electrónica.'),
            self::RESTORED => $mail->subject('Tu e.firma está activa de nuevo')
                ->line("El SAT confirmó la vigencia de tu certificado {$this->serial}. Ya puedes volver a firmar en Exclie."),
            default => $mail->subject("Tu e.firma vence en {$this->days} días")
                ->line("Tu certificado de e.firma {$this->serial} vence el {$this->validTo}. Después de esa fecha no podrás firmar recetas ni documentos en Exclie.")
                ->line('Renuévala en el SAT (SAT ID o cita) y sube la nueva en Ajustes → e.firma. Lo ya firmado sigue siendo válido.')
                ->action('Ir a mi e.firma', route('v2.settings.efirma')),
        };
    }
}
