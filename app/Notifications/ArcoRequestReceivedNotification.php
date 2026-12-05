<?php

namespace App\Notifications;

use App\Models\ArcoRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso al médico titular (responsable) y a Super Admin de una solicitud ARCO nueva. Sin datos clínicos. */
class ArcoRequestReceivedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly ArcoRequest $arco) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Solicitud de derechos ARCO {$this->arco->folio}")
            ->greeting('Hola')
            ->line('Un paciente presentó una solicitud de '.mb_strtolower(ArcoRequest::RIGHTS[$this->arco->right] ?? $this->arco->right).' de sus datos personales.')
            ->line('Plazo para responder: '.$this->arco->response_due_on?->format('d/m/Y').' (20 días hábiles, Ley Federal de Protección de Datos Personales en Posesión de los Particulares).')
            ->action('Atender la solicitud', route('c26.privacy.arco.index'));
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => 'Solicitud ARCO '.$this->arco->folio,
            'message' => 'Responde antes del '.$this->arco->response_due_on?->format('d/m/Y'),
            'type' => 'arco_request',
            'arco_request_id' => $this->arco->id,
            'action_url' => route('c26.privacy.arco.index'),
        ];
    }
}
