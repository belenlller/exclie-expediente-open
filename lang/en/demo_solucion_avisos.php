<?php

// Solución de muestra «avisos» (SolucionAvisos).

return [
    'pestana' => 'Alerts',
    'resumen' => 'One simulated night with eight monitors: what arrives, what rings and what stays silent, with the reason.',
    'titulo' => 'Alerts filtered by rules',
    'problema' => 'If every single event sends a message, staff stop paying attention. In this example the data is checked against rules as it arrives, and someone is called only when a rule is met.',
    'control' => ['etiqueta' => 'See the same night', 'con' => 'With filter', 'sin' => 'Without filter'],
    'cifra' => ['recibidos' => 'monitor messages', 'sonarian' => 'rings without a filter', 'enviados' => 'alerts with the filter'],
    'critico_bien' => 'Critical readings without an alert: :sin of :total',
    'linea' => ['titulo' => 'The night, bed by bed', 'con' => 'Each large mark is an alert; the dots are what the rules kept silent. Tap an alert to see what happened.', 'sin' => 'Without a filter, every value out of range and every loose sensor would be a call.', 'cama' => 'Bed :cama', 'ia' => 'No AI', 'mensajeria' => 'No messaging', 'callado' => 'Stayed silent', 'suena' => 'Would ring'],
    'nivel' => ['critical' => 'Critical', 'warning' => 'Lasting change', 'technical' => 'Sensor'],
    'motivo' => ['limit' => 'outside the example critical limit', 'monitor_alarm' => "the monitor's own alarm", 'sustained' => 'two minutes in a row out of range', 'repeated' => 'going in and out of range', 'sensor_off' => 'loose sensor for five minutes'],
    'signo' => ['hr' => 'Heart rate', 'spo2' => 'SpO₂', 'rr' => 'Breathing rate'],
    'persona' => ['nurse' => 'nurse', 'doctor' => 'doctor on call', 'charge' => 'charge nurse', 'backup' => 'second doctor', 'external' => 'outside specialist'],
    'aviso' => [
        'titulo' => 'What happened with this alert', 'detecta' => 'The rule catches it: :motivo.', 'enviado' => 'Message to: :a.', 'sube' => 'Nobody answered. It goes up to: :a.',
        'fallo' => 'Messaging is down. The alert is already on the ward board; still trying to reach: :a.', 'acude' => 'On it: :a. The calls stop.',
        'telefono' => 'What reaches the phone', 'telefono_no' => 'It never reached the phone: messaging was down. It would have said', 'segundos' => 'After :s s.', 'abrir' => 'Sign in to open', 'solo' => 'Only the bed and a link. No name, no data.',
        'dentro' => 'What they read inside', 'ia' => 'Text by the simulated writer, standing in for the AI', 'regla' => 'Fixed text of the rule: the AI did not answer in time',
    ],
    'porque' => ['titulo' => 'Why it stayed silent', 'ayuda' => 'What did not ring is written down too.', 'brief' => 'Brief change that corrected itself', 'sensor' => 'Loose sensor that came back soon', 'covered' => 'Someone had already been called'],
    'fallas' => ['titulo' => 'When something fails', 'ia' => 'AI down', 'ia_texto' => 'Critical alerts never wait for it. A lasting change waits :s seconds at most, then goes out with the text of the rule.', 'mensajeria' => 'Messaging down', 'mensajeria_texto' => 'The alert shows on the ward board at once, and sending keeps being retried.', 'reinicio' => 'Restart', 'reinicio_texto' => 'In the tests the process was killed again and again: no alert was lost or repeated.'],
    'externo' => ['titulo' => 'An outside specialist looks at an image', 'ayuda' => 'The link lasts 15 minutes, works only for that person, and every attempt is recorded.', 'shared' => 'Link sent by: :a', 'shown' => 'Opened by: :a', 'wrong_person' => 'Refused, not meant for: :a', 'expired' => 'Refused, link expired: :a'],
    'medido' => ['titulo' => 'Measured end to end', 'ayuda' => 'From the monitor sending to delivery, on a desktop computer (:equipo), with simulated messaging. Median and 95%.', 'critical_to_phone' => 'Critical, to the phone', 'critical_to_phone_ai_stuck' => 'Critical, with the AI stuck', 'critical_to_board_messenger_down' => 'Critical, to the board, no messaging', 'veces' => ':n times', 'ms' => 'ms'],
    'reglas' => ['titulo' => 'Rules in plain sight', 'ayuda' => 'EXAMPLE values, not clinical.', 'signo' => 'Sign', 'aviso' => 'Out of range', 'critico' => 'Critical', 'menor' => 'below :n', 'mayor' => 'above :n', 'o' => ' or ',
        'cuando' => 'One critical reading alerts at once. Other values alert after :sostenido minutes out of range, or :veces times in :ventana minutes. A loose sensor alerts after :sensor minutes.'],
    'limites' => ['titulo' => 'What it does not do', 'lista' => ['It is not for clinical use and does not detect emergencies: monitors, people and messaging are simulated.', 'The AI does not decide whether it rings, who is called or how urgent it is. It cannot silence the monitor either.', 'It does not warn when a monitor stops sending data altogether.']],
];
