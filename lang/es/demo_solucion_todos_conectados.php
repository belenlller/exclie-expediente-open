<?php

// Solución de muestra «todos conectados». El español es el texto maestro.

return [
    'pestana' => 'Todos conectados',
    'resumen' => 'Cinco empresas ficticias con sistemas distintos se entienden sin un servidor en medio. Apaga una, préndela y agrega otra con un solo archivo.',
    'titulo' => 'Todos conectados',
    'lema' => 'Cada empresa conserva su sistema y corre a su lado un programa pequeño que las conecta. Lo propio de cada una es un archivo que dice dónde está cada dato. Ninguna depende de que las demás estén prendidas.',
    'empresa' => 'Empresa :x',
    'papel' => ['a' => 'Recepción', 'b' => 'Cobros', 'c' => 'Monitores de cama', 'd' => 'Piso de hospitalización', 'e' => 'Farmacia'],
    'formato' => ['hl7v2' => 'HL7 v2', 'csv' => 'CSV', 'json' => 'JSON'],
    'mensaje' => ['patient' => 'Paciente', 'charge' => 'Cobro', 'alert' => 'Aviso'],
    'mapa' => [
        'titulo' => 'Apaga una empresa y mira qué pasa',
        'todas' => 'Todas están prendidas. En este día inventado hubo :n entregas.',
        'nueva' => 'La :x ya participa. Con ella, el mismo día tuvo :n entregas. Las demás no cambiaron su programa.',
        'apagada' => 'La :x está apagada. Mientras tanto, hubo :n entregas entre las demás.',
        'vuelve' => 'La :x volvió. Salió todo lo que esperaba: :n entregas.',
        'prendida' => 'Prendida', 'esta_apagada' => 'Apagada', 'apagar' => 'Apagar', 'prender' => 'Prender', 'agregar' => 'Agregar con su archivo',
        'pendiente' => ':n en espera', 'guarda' => 'Guarda :n para la :x', 'pausa' => 'Detener el movimiento', 'inicio' => 'Volver al inicio', 'tabla' => 'Ver los mensajes en una tabla',
        'nota' => 'Es una grabación. Cada empresa fue un programa aparte en una misma computadora, y apagarla fue cortar ese programa de golpe. Cada combinación de esta pantalla se corrió de verdad. Aquí se apaga una a la vez. Un mensaje para tres empresas cuenta como tres entregas.',
    ],
    'cuenta' => ['entregados' => 'entregas', 'perdidos' => 'perdidas', 'repetidos' => 'repetidas', 'siguieron' => 'entregas entre las demás', 'en_espera' => 'mensajes esperan a la :x; los guarda quien los envía', 'en_casa' => 'en espera dentro de la :x, en su propio sistema'],
    'tabla' => ['de' => 'De', 'para' => 'Para', 'que' => 'Mensaje', 'entregados' => 'Entregados', 'espera' => 'En espera'],
    'mismo' => [
        'titulo' => 'El mismo paciente, escrito como lo escribe cada quien',
        'texto' => 'La fecha de nacimiento está marcada. Es el mismo día en los seis recuadros.',
        'comun' => 'Formato común', 'solo' => 'A su sistema entran solo los datos que usa, pero lo recibido queda completo en el registro del programa que las conecta. Antes de entregar un mensaje, el programa lo vuelve a leer y lo compara. Si algo cambió, lo aparta.',
    ],
    'archivo' => [
        'titulo' => 'Lo distinto de cada empresa cabe en un archivo',
        'texto' => 'El archivo de la Empresa E tiene :n renglones. Lo revisa ella sola, en su computadora, con datos inventados y sin avisar a nadie.',
        'parte' => 'Una parte del archivo: dónde está cada dato de un cobro', 'revisa' => 'Lo que dijo la revisión', 'paso' => 'Pasó:', 'fallo' => 'Falló:',
        'lista' => 'Además hay que acordar con cada empresa qué se envía y a quién, e intercambiar una clave. Las demás agregan un renglón y no se detienen.',
        'con_error' => 'Un dato apunta a un lugar que no existe. La revisión lo dice antes de que el archivo se use con alguien.',
        'probar' => 'Ver qué pasa con un error', 'corregir' => 'Ver el archivo correcto',
    ],
    'revision' => [
        'formed' => 'El archivo está bien formado', 'sample' => 'La muestra se puede leer', 'translated' => 'Cada mensaje llega al formato común', 'numbers' => 'Los números de mensaje no se repiten',
        'promised' => 'Todo lo que el archivo promete aparece en la muestra', 'mandatory' => 'Si falta un dato obligatorio, el mensaje se aparta', 'written_patient' => 'Lo que envían los demás se puede escribir aquí',
        'delivers' => 'La muestra se entrega, y el mismo archivo otra vez no agrega nada', 'twice' => 'Lo que llega dos veces se escribe una', 'newer' => 'Entiende un mensaje de una versión 1.x más nueva', 'other' => 'Aparta un mensaje de la versión 2.0 y dice por qué',
    ],
    'fallas' => [
        'titulo' => 'Cuando algo sale mal',
        'cortes' => 'Apagones al azar', 'cortes_texto' => 'Cortamos los programas :n veces, en :rondas rondas, mientras se enviaban mensajes. De :total entregas esperadas: :perdidos perdidas y :repetidos repetidas.',
        'congelada' => 'Una que no contesta', 'congelada_texto' => 'La :x se congeló sin apagarse. Hubo :n entregas entre las demás, que guardaron :w para la :x. Al volver, los recibió: :perdidos perdidos y :repetidos repetidos.',
        'invalido' => 'Un mensaje con error', 'invalido_texto' => 'El mensaje :numero de la :x traía la fecha 30 de febrero. Se apartó con su motivo. Lo demás que envió ese día sí llegó: :n entregas.',
        'version' => 'Versiones distintas', 'version_texto' => 'Las versiones 1.0 y 1.1 trabajan juntas: la :x no conoce el dato nuevo, lo deja fuera y lo anota. Un mensaje de la versión 2.0 se aparta, y el motivo dice en qué versión viene y cuál lee quien lo recibe. El siguiente mensaje entró.',
        'nota' => 'Medido con datos inventados y en una sola computadora. No se probó con una red real, un corte de luz ni un disco dañado.',
    ],
    'ganan' => [
        'titulo' => 'Todos ganan', 'quien' => 'Quién', 'aporta' => 'Qué aporta', 'recibe' => 'Qué recibe',
        'empresa' => 'Cada empresa', 'empresa_aporta' => 'Un archivo y su mantenimiento, el programa que la conecta y horas de su gente.', 'empresa_recibe' => 'Datos de las demás en su propio formato. Conserva su sistema.',
        'nueva' => 'La empresa que llega', 'nueva_aporta' => 'Su archivo ya revisado.', 'nueva_recibe' => 'Una forma de entrar sin que las demás cambien su programa.',
        'hospital' => 'El hospital', 'hospital_aporta' => 'Decide qué se comparte, con quién y para qué.', 'hospital_recibe' => 'Lo que se busca: agregar un sistema sin detener los otros.',
        'personal' => 'El personal', 'personal_aporta' => 'Captura el dato una vez, donde le toca.', 'personal_recibe' => 'Podría volver a escribir menos los datos que se comparten.',
        'paciente' => 'El paciente', 'paciente_aporta' => 'Su consentimiento, cuando haga falta.', 'paciente_recibe' => 'Podría repetir menos sus datos en cada ventanilla.',
    ],
    'antes' => ['titulo' => 'Antes de usarlo con datos reales', 'lista' => [
        'Hacen falta el consentimiento que pida la ley, contratos entre las partes y una revisión de seguridad.',
        'El código no tiene costo de licencia. Ponerlo a trabajar sí ocupa horas de la gente de cada empresa.',
        'Falta cifrar la comunicación y los archivos guardados. Aquí cada mensaje va firmado, pero no cifrado.',
        'El gobierno de Japón desarrolla un servicio público para compartir documentos y datos clínicos. Esto podría complementarlo en lo que ese servicio no abarque. No hemos comprobado que funcionen juntos.',
    ]],
    'limites' => ['titulo' => 'Lo que este ejemplo no hace', 'lista' => [
        'Todo es simulado: empresas, pacientes, cobros y avisos. No sirve para uso clínico.',
        'Es un formato propio de este ejemplo. No es un estándar nacional ni un sello oficial.',
        'Solo cubre pacientes, cobros y avisos. No cancela cobros ni une a pacientes con números distintos.',
        'Los avisos muestran que el mensaje llega. No sustituyen la alarma del monitor.',
    ]],
];
