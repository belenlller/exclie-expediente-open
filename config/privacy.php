<?php

/*
| Portal del paciente y privacidad (Cumplimiento 2026, Fase 3 — LFPDPPP DOF 20-mar-2025).
| El texto legal vive en las vistas; aquí solo la versión vigente de cada documento. Subir la versión de un documento
| con requires_acceptance obliga a reaceptarlo al entrar (EnsureLegalDocumentsAccepted).
*/
return [
    // Correo del departamento de datos personales de la instalación (avisos de vulneración y textos legales).
    'contact_email' => env('PRIVACY_CONTACT_EMAIL', 'privacidad@ejemplo.test'),

    'documents' => [
        'privacy_integral' => [
            'title' => 'Aviso de privacidad integral',
            'version' => '2026-10-21',
            'effective_from' => '2026-10-21',
            'view' => 'legal.partials.privacy-integral',
            'requires_acceptance' => true,
        ],
        'privacy_simplified' => [
            'title' => 'Aviso de privacidad simplificado',
            'version' => '2026-10-21',
            'effective_from' => '2026-10-21',
            'view' => 'legal.partials.privacy-simplified',
            'requires_acceptance' => false,
        ],
        'terms' => [
            'title' => 'Condiciones del servicio',
            'version' => '2026-10-19',
            'effective_from' => '2026-10-19',
            'view' => 'legal.terms',
            'requires_acceptance' => true,
        ],
    ],

    // Documentos que el paciente acepta en el portal (los de requires_acceptance de esta lista).
    'patient_required' => ['privacy_integral', 'terms'],

    // Consentimientos expresos y revocables (art. 8: datos sensibles de salud con consentimiento expreso).
    'consent_version' => '2026-10-21',
    'consent_purposes' => [
        'health_data' => 'Tratamiento de mis datos de salud',
        'ai' => 'Uso de inteligencia artificial con mi expediente',
        'telemedicine' => 'Atención a distancia (telemedicina)',
        'share_doctors' => 'Compartir mi expediente con otros médicos',
    ],

    // ARCO: respuesta en 20 días y, si procede, hacerla efectiva en 15 más. Días hábiles (sin fines de semana ni los
    // descansos obligatorios del art. 74 LFT); la ampliación se permite una vez por un periodo igual, justificada.
    'arco' => [
        'response_days' => 20,
        'effective_days' => 15,
        'business_days' => true,
        'extra_holidays' => [], // 'AAAA-MM-DD' (p. ej. 1 de octubre en transmisión del Ejecutivo Federal)
    ],

    'export' => [
        'disk' => env('PRIVACY_EXPORT_DISK', 'local'),
        'retention_hours' => 72,
    ],
];
