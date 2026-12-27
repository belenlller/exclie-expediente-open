<?php

// Example solution “everyone connected”.

return [
    'pestana' => 'Everyone connected',
    'resumen' => 'Five invented companies with different systems understand each other with no server in the middle. Switch one off, switch it on again and add another with a single file.',
    'titulo' => 'Everyone connected',
    'lema' => 'Each company keeps its system and runs a small connecting program beside it. What is particular to each one is a file that says where each value is. None of them needs the others to be switched on.',
    'empresa' => 'Company :x',
    'papel' => ['a' => 'Reception', 'b' => 'Billing', 'c' => 'Bedside monitors', 'd' => 'Hospital ward', 'e' => 'Pharmacy'],
    'formato' => ['hl7v2' => 'HL7 v2', 'csv' => 'CSV', 'json' => 'JSON'],
    'mensaje' => ['patient' => 'Patient', 'charge' => 'Charge', 'alert' => 'Alert'],
    'mapa' => [
        'titulo' => 'Switch a company off and see what happens',
        'todas' => 'All of them are on. There were :n deliveries on this invented day.',
        'nueva' => ':x now takes part. With it, the same day had :n deliveries. The others did not change their programs.',
        'apagada' => ':x is off. Meanwhile, there were :n deliveries among the others.',
        'vuelve' => ':x is back. Everything that was waiting went out: :n deliveries.',
        'prendida' => 'On', 'esta_apagada' => 'Off', 'apagar' => 'Switch off', 'prender' => 'Switch on', 'agregar' => 'Add it with its file',
        'pendiente' => ':n waiting', 'guarda' => 'Keeps :n for :x', 'pausa' => 'Stop the movement', 'inicio' => 'Back to the start', 'tabla' => 'See the messages in a table',
        'nota' => 'This is a recording. Each company was a separate program on one computer, and switching it off meant killing that program. Every combination on this screen was really run. Here, one is switched off at a time. A message for three companies counts as three deliveries.',
    ],
    'cuenta' => ['entregados' => 'deliveries', 'perdidos' => 'lost', 'repetidos' => 'repeated', 'siguieron' => 'deliveries among the others', 'en_espera' => 'messages waiting for :x, kept by whoever sends them', 'en_casa' => 'waiting inside :x, in its own system'],
    'tabla' => ['de' => 'From', 'para' => 'To', 'que' => 'Message', 'entregados' => 'Delivered', 'espera' => 'Waiting'],
    'mismo' => [
        'titulo' => 'The same patient, written the way each one writes',
        'texto' => 'The birth date is marked. It is the same day in all six boxes.',
        'comun' => 'Common format', 'solo' => 'Only the values a company uses go into its system, but the full message stays in the log of the program that connects them. Before handing over a message, the program reads it again and compares it. If anything changed, it sets the message aside.',
    ],
    'archivo' => [
        'titulo' => 'What is different about each company fits in one file',
        'texto' => 'Company E’s file has :n lines. It checks the file alone, on its own computer, with invented data and without telling anyone.',
        'parte' => 'Part of the file: where each value of a charge is', 'revisa' => 'What the check said', 'paso' => 'Passed:', 'fallo' => 'Failed:',
        'lista' => 'It also takes an agreement with each company on what is sent and to whom, and the exchange of a key. The others add one line and do not stop.',
        'con_error' => 'One value points to a place that does not exist. The check says so before the file is used with anyone.',
        'probar' => 'See what happens with a mistake', 'corregir' => 'See the correct file',
    ],
    'revision' => [
        'formed' => 'The file is well formed', 'sample' => 'The sample can be read', 'translated' => 'Every message reaches the common format', 'numbers' => 'Message numbers do not repeat',
        'promised' => 'Everything the file promises appears in the sample', 'mandatory' => 'If a mandatory value is missing, the message is set aside', 'written_patient' => 'What the others send can be written here',
        'delivers' => 'The sample is delivered, and the same file again adds nothing', 'twice' => 'What arrives twice is written once', 'newer' => 'It understands a message of a newer 1.x version', 'other' => 'It sets a version 2.0 message aside and says why',
    ],
    'fallas' => [
        'titulo' => 'When something goes wrong',
        'cortes' => 'Cuts at random', 'cortes_texto' => 'We killed the programs :n times, in :rondas rounds, while messages were being sent. Of :total deliveries due: :perdidos lost and :repetidos repeated.',
        'congelada' => 'One that does not answer', 'congelada_texto' => ':x froze without switching off. There were :n deliveries among the others, which kept :w for :x. When it came back it received them: :perdidos lost and :repetidos repeated.',
        'invalido' => 'A message with a mistake', 'invalido_texto' => 'Message :numero from :x carried the date February 30. It was set aside with its reason. Everything else it sent that day arrived: :n deliveries.',
        'version' => 'Different versions', 'version_texto' => 'Versions 1.0 and 1.1 work together: :x does not know the new value, leaves it out and notes it. A version 2.0 message is set aside, and the reason says which version it came in and which one the receiver reads. The next message went in.',
        'nota' => 'Measured with invented data on a single computer. It was not tried with a real network, a power cut or a damaged disk.',
    ],
    'ganan' => [
        'titulo' => 'Everybody wins', 'quien' => 'Who', 'aporta' => 'What they contribute', 'recibe' => 'What they receive',
        'empresa' => 'Each company', 'empresa_aporta' => 'One file and its upkeep, running the connecting program, and hours of its staff.', 'empresa_recibe' => 'Data from the others in its own format. It keeps its system.',
        'nueva' => 'The company that joins', 'nueva_aporta' => 'Its file, already checked.', 'nueva_recibe' => 'A way in, without the others changing their programs.',
        'hospital' => 'The hospital', 'hospital_aporta' => 'Decides what is shared, with whom and what for.', 'hospital_recibe' => 'The aim: adding a system without stopping the others.',
        'personal' => 'The staff', 'personal_aporta' => 'Enter each value once, where it belongs.', 'personal_recibe' => 'May have to retype shared values less often.',
        'paciente' => 'The patient', 'paciente_aporta' => 'Consent, when it is needed.', 'paciente_recibe' => 'May have to repeat the same details less often at each desk.',
    ],
    'antes' => ['titulo' => 'Before using it with real data', 'lista' => [
        'It needs the consent the law asks for, contracts between the parties and a security review.',
        'The code has no licence cost. Putting it to work does take hours of each company’s staff.',
        'Encryption is missing, both on the way and in the stored files. Here each message is signed, but not encrypted.',
        'Japan’s government is developing a public service for sharing clinical documents and data. This could complement it where that service does not reach. We have not checked that they work together.',
    ]],
    'limites' => ['titulo' => 'What this example does not do', 'lista' => [
        'Everything is simulated: companies, patients, charges and alerts. It is not for clinical use.',
        'The format belongs to this example. It is not a national standard and carries no official approval.',
        'It covers only patients, charges and alerts. It does not cancel charges or join patients with different numbers.',
        'The alerts show that a message arrives. They do not replace the alarm of the monitor.',
    ]],
];
