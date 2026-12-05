<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Correo de recordatorio de cita al paciente (español).
 *
 * Recibe datos YA formateados en la zona horaria de la organización
 * (AppointmentReminderService::context). Sin datos clínicos.
 */
class AppointmentReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array<string, mixed> $data */
    public function __construct(public array $data) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Recordatorio de su cita: '.$this->data['date_label'].', '.$this->data['time_label'],
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.appointment-reminder',
            with: ['c' => $this->data],
        );
    }
}
