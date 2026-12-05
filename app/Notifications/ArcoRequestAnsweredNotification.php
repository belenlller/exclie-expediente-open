<?php

namespace App\Notifications;

use App\Models\ArcoRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso al paciente de cada avance de su solicitud ARCO (ampliación, respuesta, cumplimiento). */
class ArcoRequestAnsweredNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly ArcoRequest $arco, private readonly string $action) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        // Las cuentas creadas sin correo real usan @patient.exclie.invalid: solo aviso dentro del portal.
        return str_ends_with((string) ($notifiable->email ?? ''), '@patient.exclie.invalid') ? ['database'] : ['database', 'mail'];
    }

    private function summary(): string
    {
        return match ($this->action) {
            'extend' => 'Tu médico amplió el plazo de respuesta hasta el '.$this->arco->response_due_on?->format('d/m/Y').'.',
            'respond' => $this->arco->resolution === 'granted'
                ? 'Tu solicitud es procedente; se hará efectiva a más tardar el '.$this->arco->effective_due_on?->format('d/m/Y').'.'
                : 'Tu solicitud fue respondida como improcedente. Revisa el motivo en el portal.',
            default => 'Tu solicitud ya se hizo efectiva.',
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Tu solicitud {$this->arco->folio} tiene novedades")
            ->greeting('Hola')
            ->line($this->summary())
            ->action('Ver mi solicitud', route('c26.portal.privacy'));
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => 'Solicitud '.$this->arco->folio,
            'message' => $this->summary(),
            'type' => 'arco_request_update',
            'arco_request_id' => $this->arco->id,
            'action_url' => route('c26.portal.privacy'),
        ];
    }
}
