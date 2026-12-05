<?php

namespace App\Notifications;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PatientCreatedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Patient $patient,
        public User $createdBy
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
            ->subject('Nuevo paciente registrado en Exclie')
            ->greeting('Hola Dr./Dra. '.$notifiable->name)
            ->line('Un nuevo paciente ha sido registrado por '.$this->createdBy->name.' (Recepción).')
            ->line('Paciente: '.$this->patient->full_name)
            ->line('CURP: '.($this->patient->curp ?? 'N/A'))
            ->action('Ver Paciente', route('clinical.patients.show', $this->patient->id))
            ->line('Por favor revise la información del paciente antes de la consulta.');
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => 'Nuevo paciente registrado',
            'message' => $this->patient->full_name.' fue registrado por '.$this->createdBy->name,
            'patient_id' => $this->patient->id,
            'patient_name' => $this->patient->full_name,
            'created_by' => $this->createdBy->name,
            'type' => 'patient_created',
            'action_url' => route('clinical.patients.show', $this->patient->id),
        ];
    }
}
