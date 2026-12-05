<?php

namespace App\Notifications;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ConsultationAccessApprovedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Patient $patient,
        public User $approver
    ) {
        $this->afterCommit = true;
    }

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Acceso autorizado a consultas de un paciente')
            ->greeting('Hola '.$notifiable->name)
            ->line('Tu solicitud para ver todas las consultas del paciente '.$this->patient->full_name.' fue aprobada por '.$this->approver->name.'.')
            ->action('Abrir expediente', route('clinical.patients.show', $this->patient->id));
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => 'Acceso a consultas autorizado',
            'message' => 'Se autorizó tu acceso completo al historial de '.$this->patient->full_name,
            'patient_id' => $this->patient->id,
            'approver_id' => $this->approver->id,
            'type' => 'consultation_access_approved',
            'action_url' => route('clinical.patients.show', $this->patient->id),
        ];
    }
}
