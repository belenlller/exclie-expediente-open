<?php

namespace App\Notifications;

use App\Mail\AppointmentReminderMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Recordatorio de cita por correo (lo dispara `exclie:appointments:send-reminders`).
 * Se envía on-demand (Notification::route('mail', ...)) al correo del paciente.
 */
class AppointmentReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<string, mixed> $data contexto ya formateado (AppointmentReminderService::context) */
    public function __construct(
        public int $appointmentId,
        public array $data,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): AppointmentReminderMail
    {
        return (new AppointmentReminderMail($this->data))
            ->to($notifiable->routeNotificationFor('mail', $this));
    }
}
