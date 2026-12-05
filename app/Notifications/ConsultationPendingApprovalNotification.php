<?php

namespace App\Notifications;

use App\Models\Consultation;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ConsultationPendingApprovalNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Consultation $consultation,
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
        $patient = $this->consultation->patient;

        return (new MailMessage)
            ->subject('Consulta pendiente de aprobación')
            ->greeting('Hola Dr./Dra. '.$notifiable->name)
            ->line($this->createdBy->name.' (Enfermería) ha creado una consulta que requiere su aprobación.')
            ->line('Paciente: '.($patient?->full_name ?? 'N/A'))
            ->line('Fecha: '.$this->consultation->consulted_at?->format('d/m/Y H:i'))
            ->action('Revisar Consulta', route('clinical.consultations.show', $this->consultation->id))
            ->line('Por favor revise y apruebe la consulta para que quede registrada.');
    }

    public function toDatabase(object $notifiable): array
    {
        $patient = $this->consultation->patient;

        return [
            'title' => 'Consulta pendiente de aprobación',
            'message' => ($patient?->full_name ?? 'Paciente').' - Consulta por '.$this->createdBy->name,
            'consultation_id' => $this->consultation->id,
            'patient_id' => $patient?->id,
            'patient_name' => $patient?->full_name,
            'created_by' => $this->createdBy->name,
            'type' => 'consultation_pending_approval',
            'action_url' => route('clinical.consultations.show', $this->consultation->id),
        ];
    }
}
