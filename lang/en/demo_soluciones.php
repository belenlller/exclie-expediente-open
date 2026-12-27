<?php

// Textos comunes de las soluciones de muestra del sitio de demostración de la edición de Japón (CatalogoDeSoluciones).

return [
    'titulo' => 'Example solutions by problem',
    'intro' => 'These pages take problems that healthcare teams have described publicly and show a working example for each one. Choose a topic.',
    'inicio' => 'Overview',
    'abrir' => 'Open',
    'ficticio' => 'Every patient, payer, amount, percentage and record or invoice number shown here is fictitious.',
    'uso' => 'What you enter is used only for the calculation. Do not enter information about real people.',
    'invalida' => 'Some values were out of range, so the example values are shown.',
    // Tarjetas del índice (TarjetasDelIndice): el problema y su resultado. Las cifras las pone el código, desde cada corrida grabada.
    'tarjetas' => [
        'datos-unidos' => [
            'problema' => 'An exam typed under the wrong number can end up in someone else’s record, and patients are then miscounted.',
            'resultado' => 'Of :total invented exams, :bien were filed where they belong, :revision wait for a person and :mal ended up in someone else’s record.',
        ],
        'cobros' => [
            'problema' => 'When the same exam is typed several times before it is billed, mistakes may go unnoticed until month end.',
            'resultado' => 'It is typed once. The close of an invented month of :n exams compared work done, charges and invoices, and found no difference.',
        ],
        'mudanza' => [
            'problema' => 'If the move to a new system is cut short, exams can be doubled or lost without anyone noticing.',
            'resultado' => ':iguales of :veces loads cut at random points ended the same as one without cuts.',
        ],
        'avisos' => [
            'problema' => 'When monitors ring for everything, it is hard to tell what matters.',
            'resultado' => 'In one simulated night, :antes possible alerts became :avisos, each with its reason.',
        ],
        'ia-sin-esperas' => [
            'problema' => 'When the AI searches the documents for every question, people wait for the answer to start.',
            'resultado' => 'Compared with searching after the question and showing the finished answer, it starts after :con s instead of :sin s (median of :n runs). It also shows where it came from.',
        ],
        'llenar-bien' => [
            'problema' => 'In a hurry it is easy to type something wrong or leave it blank.',
            'resultado' => 'Of :total planted mistakes, a blank form let :antes through and the new screen :con. A program measured it; it has not been tried with people yet.',
        ],
        'todos-conectados' => [
            'problema' => 'When several systems depend on one in the middle and that one stops, data stops moving between all of them.',
            'resultado' => 'Each company talks straight to the others. In a test on a single computer we killed the programs :cortes times: out of :total deliveries due, :perdidas were lost and :repetidas were repeated.',
        ],
    ],
    'problema' => 'Problem',
    'resultado' => 'Result',

    // Con qué se midió.
    'equipo' => 'a 10-core CPU',
    'modelo' => 'Claude Opus 5.6',
];
