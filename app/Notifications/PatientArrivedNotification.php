<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Models\Patient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class PatientArrivedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Appointment $appointment,
        public Patient $patient
    ) {
        $this->afterCommit = true;
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => 'Paciente en consultorio',
            'message' => $this->patient->full_name.' ha llegado para su cita',
            'appointment_id' => $this->appointment->id,
            'patient_id' => $this->patient->id,
            'patient_name' => $this->patient->full_name,
            'appointment_time' => $this->appointment->start?->format('H:i'),
            'type' => 'patient_arrived',
            'action_url' => route('clinical.patients.show', $this->patient->id),
        ];
    }
}
