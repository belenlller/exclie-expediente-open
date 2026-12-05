<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Enlace firmado para vincular una cuenta de Google a una cuenta de Exclie que
 * ya existía con el mismo correo (H-006). Se usa cuando el usuario no recuerda
 * o nunca tuvo una contraseña usable.
 */
class LinkGoogleAccountNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $url,
        private readonly int $minutes,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Vincula tu cuenta de Google con Exclie')
            ->greeting('Hola')
            ->line('Alguien (probablemente tú) intentó entrar a Exclie con una cuenta de Google que usa este mismo correo.')
            ->line('Para vincularla a tu cuenta de Exclie, abre este enlace. Caduca en '.$this->minutes.' minutos.')
            ->action('Vincular mi cuenta de Google', $this->url)
            ->line('Si no fuiste tú, ignora este correo: tu cuenta sigue igual.');
    }
}
