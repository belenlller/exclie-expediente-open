<?php

// Textos comunes de las soluciones de muestra del sitio de demostración de la edición de Japón (CatalogoDeSoluciones).

return [
    'titulo' => 'Soluciones de ejemplo por problema',
    'intro' => 'Estas páginas toman problemas que equipos de salud han descrito en público y enseñan un ejemplo funcionando de cada uno. Elige un tema.',
    'inicio' => 'Índice',
    'abrir' => 'Abrir',
    'ficticio' => 'Todos los pacientes, dependencias, importes, porcentajes y folios que se ven aquí son ficticios.',
    'uso' => 'Lo que escribas solo se usa para el cálculo. No escribas datos de personas reales.',
    'invalida' => 'Algún valor estaba fuera de rango, así que se muestran los valores de ejemplo.',
    // Tarjetas del índice (TarjetasDelIndice): el problema y su resultado. Las cifras las pone el código, desde cada corrida grabada.
    'tarjetas' => [
        'datos-unidos' => [
            'problema' => 'Si un estudio se teclea con el número equivocado, puede acabar en el expediente de otra persona, y los pacientes se cuentan mal.',
            'resultado' => 'De :total estudios inventados, :bien quedaron donde debían, :revision esperan a una persona y :mal acabaron en un expediente ajeno.',
        ],
        'cobros' => [
            'problema' => 'Cuando el mismo estudio se captura varias veces para cobrarlo, los errores pueden pasar sin verse hasta fin de mes.',
            'resultado' => 'Se captura una vez. El cierre de un mes inventado de :n estudios comparó lo hecho, lo cargado y lo facturado, sin diferencias.',
        ],
        'mudanza' => [
            'problema' => 'Si se corta el paso a un sistema nuevo, puede haber estudios dobles o perdidos sin que nadie lo note.',
            'resultado' => ':iguales de :veces cargas cortadas al azar terminaron igual que una sin cortes.',
        ],
        'avisos' => [
            'problema' => 'Cuando los monitores suenan por todo, cuesta distinguir lo que importa.',
            'resultado' => 'En una noche simulada, :antes posibles avisos quedaron en :avisos, cada uno con su motivo.',
        ],
        'ia-sin-esperas' => [
            'problema' => 'Si la IA busca en los documentos con cada pregunta, quien pregunta espera a que empiece la respuesta.',
            'resultado' => 'Frente a buscar después de la pregunta y enseñar la respuesta al terminar, empieza a los :con s en lugar de :sin s (mediana de :n repeticiones). También enseña de dónde salió.',
        ],
        'llenar-bien' => [
            'problema' => 'Con prisa es fácil teclear un dato equivocado o dejarlo vacío.',
            'resultado' => 'De :total errores puestos a propósito, una pantalla en blanco dejó pasar :antes y la nueva :con. Lo midió un programa; todavía no se prueba con personas.',
        ],
        'todos-conectados' => [
            'problema' => 'Cuando varios sistemas dependen de uno en medio, si ese se detiene, se detiene el paso de datos entre todos.',
            'resultado' => 'Cada empresa habla directo con las demás. En una prueba en una sola computadora cortamos los programas :cortes veces: de :total entregas esperadas hubo :perdidas perdidas y :repetidas repetidas.',
        ],
    ],
    'problema' => 'Problema',
    'resultado' => 'Resultado',

    // Con qué se midió.
    'equipo' => 'una CPU de 10 núcleos',
    'modelo' => 'Claude Opus 5.6',
];
