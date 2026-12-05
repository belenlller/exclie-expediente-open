<x-mail::message>
# Recordatorio de su cita

{{ $c['patient_first_name'] ? 'Hola '.$c['patient_first_name'].',' : 'Hola,' }}

Le recordamos que tiene una cita con **{{ $c['doctor_name'] }}**:

- **Fecha:** {{ $c['date_label'] }}
- **Hora:** {{ $c['time_label'] }}
@if ($c['is_telemedicine'] && $c['meet_link'])
- **Modalidad:** videollamada
@elseif ($c['address'])
- **Lugar:** {{ $c['address'] }}
@endif

@if ($c['is_telemedicine'] && $c['meet_link'])
<x-mail::button :url="$c['meet_link']">
Entrar a la videollamada
</x-mail::button>
@endif

**¿Necesita cancelar o cambiar su cita?** Comuníquese con el consultorio{{ $c['office_phone'] ? ' al '.$c['office_phone'] : '' }} con anticipación para ofrecer el espacio a otro paciente.

Gracias,<br>
{{ $c['organization_name'] }}

<x-slot:subcopy>
Este es un mensaje automático enviado a través de Exclie; por favor no responda a este correo. Si no desea recibir recordatorios, pídalo en su consultorio.
</x-slot:subcopy>
</x-mail::message>
