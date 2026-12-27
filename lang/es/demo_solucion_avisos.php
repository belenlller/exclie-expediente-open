<?php

// Solución de muestra «avisos» (SolucionAvisos).

return [
    'pestana' => 'Avisos',
    'resumen' => 'Una noche simulada con ocho monitores: qué llega, qué suena y qué se calla, con su motivo.',
    'titulo' => 'Avisos filtrados por reglas',
    'problema' => 'Si llega un mensaje por cada cosa que pasa, el personal deja de hacer caso. En este ejemplo los datos se comparan con reglas conforme llegan, y solo se llama a alguien cuando una regla lo pide.',
    'control' => ['etiqueta' => 'Ver la misma noche', 'con' => 'Con filtro', 'sin' => 'Sin filtro'],
    'cifra' => ['recibidos' => 'mensajes de los monitores', 'sonarian' => 'veces sonaría sin filtro', 'enviados' => 'avisos con filtro'],
    'critico_bien' => 'Lecturas críticas sin aviso: :sin de :total',
    'linea' => ['titulo' => 'La noche, cama por cama', 'con' => 'Cada marca grande es un aviso; los puntos son lo que las reglas dejaron sin aviso. Toca un aviso para ver qué pasó.', 'sin' => 'Sin filtro, cada salida de rango y cada sensor suelto sería una llamada.', 'cama' => 'Cama :cama', 'ia' => 'Sin IA', 'mensajeria' => 'Sin mensajería', 'callado' => 'No se avisó', 'suena' => 'Sonaría'],
    'nivel' => ['critical' => 'Crítico', 'warning' => 'Cambio sostenido', 'technical' => 'Sensor'],
    'motivo' => ['limit' => 'fuera del límite crítico de ejemplo', 'monitor_alarm' => 'alarma del propio monitor', 'sustained' => 'dos minutos seguidos fuera de rango', 'repeated' => 'entra y sale de rango', 'sensor_off' => 'sensor suelto cinco minutos'],
    'signo' => ['hr' => 'Frecuencia cardiaca', 'spo2' => 'SpO₂', 'rr' => 'Frecuencia respiratoria'],
    'persona' => ['nurse' => 'enfermería', 'doctor' => 'médico de guardia', 'charge' => 'jefa de turno', 'backup' => 'segundo médico', 'external' => 'especialista externo'],
    'aviso' => [
        'titulo' => 'Qué pasó con este aviso', 'detecta' => 'La regla lo detecta: :motivo.', 'enviado' => 'Mensaje a :a.', 'sube' => 'Nadie contestó. Sube a :a.',
        'fallo' => 'La mensajería no responde. El aviso ya está en el tablero de la sala; se reintenta con :a.', 'acude' => 'Acude :a. Se deja de llamar.',
        'telefono' => 'Lo que llega al teléfono', 'telefono_no' => 'Al teléfono no llegó: la mensajería estaba caída. Habría dicho', 'segundos' => 'A los :s s.', 'abrir' => 'Abrir con sesión', 'solo' => 'Solo la cama y un enlace. Ni nombre ni datos.',
        'dentro' => 'Lo que se lee al entrar', 'ia' => 'Texto del redactor simulado, en el lugar de la IA', 'regla' => 'Texto fijo de la regla: la IA no contestó a tiempo',
    ],
    'porque' => ['titulo' => 'Por qué no se avisó', 'ayuda' => 'También queda escrito lo que no sonó.', 'brief' => 'Cambio breve que se corrigió solo', 'sensor' => 'Sensor suelto que volvió pronto', 'covered' => 'Ya había alguien avisado'],
    'fallas' => ['titulo' => 'Cuando algo falla', 'ia' => 'IA caída', 'ia_texto' => 'Lo crítico nunca la espera. Un cambio sostenido la espera :s segundos como máximo y sale con el texto de la regla.', 'mensajeria' => 'Mensajería caída', 'mensajeria_texto' => 'El aviso aparece al momento en el tablero de la sala y se sigue intentando.', 'reinicio' => 'Reinicio', 'reinicio_texto' => 'Se apagó el proceso de golpe una y otra vez durante las pruebas: ningún aviso se perdió ni se repitió.'],
    'externo' => ['titulo' => 'Un especialista de fuera mira una imagen', 'ayuda' => 'El enlace dura 15 minutos, sirve solo a esa persona y cada intento queda registrado.', 'shared' => 'El :a manda el enlace', 'shown' => 'Lo abre: :a', 'wrong_person' => 'Rechazado, no era para: :a', 'expired' => 'Rechazado, ya caducó: :a'],
    'medido' => ['titulo' => 'Tiempo medido de punta a punta', 'ayuda' => 'Del envío del monitor a la entrega, en un equipo de escritorio (:equipo), con mensajería simulada. Mediana y 95 %.', 'critical_to_phone' => 'Crítico, al teléfono', 'critical_to_phone_ai_stuck' => 'Crítico, con la IA trabada', 'critical_to_board_messenger_down' => 'Crítico, al tablero, sin mensajería', 'veces' => ':n veces', 'ms' => 'ms'],
    'reglas' => ['titulo' => 'Reglas a la vista', 'ayuda' => 'Valores de EJEMPLO, no clínicos.', 'signo' => 'Signo', 'aviso' => 'Fuera de rango', 'critico' => 'Crítico', 'menor' => 'menos de :n', 'mayor' => 'más de :n', 'o' => ' o ',
        'cuando' => 'Una lectura crítica avisa de inmediato. Lo demás avisa tras :sostenido minutos fuera de rango o :veces salidas en :ventana minutos. Un sensor suelto avisa a los :sensor minutos.'],
    'limites' => ['titulo' => 'Qué no hace', 'lista' => ['No sirve para uso clínico ni detecta urgencias: los monitores, las personas y la mensajería son simulados.', 'La IA no decide si suena, a quién ni con qué prioridad. Tampoco apaga la alarma del monitor.', 'No avisa si un monitor deja de mandar datos por completo.']],
];
