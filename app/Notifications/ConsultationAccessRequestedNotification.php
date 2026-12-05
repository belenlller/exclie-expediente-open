<?php

namespace App\Notifications;

use App\Models\Patient;
use App\Models\PatientConsultationAccessRequest;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ConsultationAccessRequestedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Patient $patient,
        public User $requester,
        public PatientConsultationAccessRequest $accessRequest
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
            ->subject('Solicitud de acceso a consultas de un paciente')
            ->greeting('Hola Dr./Dra. '.$notifiable->name)
            ->line($this->requester->name.' solicita acceso a las consultas previas del paciente '.$this->patient->full_name.'.')
            ->line('Por favor revisa el expediente y autoriza si corresponde.')
            ->action('Revisar expediente', route('clinical.patients.show', $this->patient->id));
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => 'Solicitud de acceso a consultas',
            'message' => $this->requester->name.' solicita ver las consultas de '.$this->patient->full_name,
            'patient_id' => $this->patient->id,
            'patient_name' => $this->patient->full_name,
            'request_id' => $this->accessRequest->id,
            'requester_id' => $this->requester->id,
            'type' => 'consultation_access_requested',
            'action_url' => route('clinical.patients.show', $this->patient->id),
        ];
    }
}
