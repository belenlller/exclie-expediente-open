<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso al médico cada vez que se desbloquea su e.firma (custodia: el titular debe enterarse de cada uso). */
class SigningUnlockedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $when,
        private readonly string $until,
        private readonly ?string $ip,
        private readonly string $device,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Tu e.firma se desbloqueó en Exclie')
            ->greeting('Hola')
            ->line("Tu e.firma se desbloqueó para firmar el {$this->when}, hasta las {$this->until}.")
            ->line('Desde: '.($this->ip ?: 'IP desconocida').' · '.$this->device)
            ->line('Si no fuiste tú, entra a Ajustes → e.firma y da clic en "Bloquear ahora", cambia tu contraseña de Exclie y avísanos.')
            ->action('Revisar mi e.firma', route('v2.settings.efirma'));
    }
}
