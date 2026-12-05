<?php

/**
 * Novedades que ve el personal al entrar (diálogo en LayoutV2, reabrible desde el menú de usuario).
 * audiencia: todos | firma (ComplianceRollout activo) | sin_firma (el resto).
 */
return [
    'actual' => '2026-10-cumplimiento',

    'publicaciones' => [
        '2026-10-cumplimiento' => [
            'titulo' => 'Exclie al día con la ley 2026',
            'fecha' => '2026-10-19',
            'roles' => ['Super Admin', 'Administrador', 'Médico', 'Asistente', 'Enfermería'],
            'diapositivas' => [
                [
                    'audiencia' => 'todos',
                    'icono' => 'mdi-scale-balance',
                    'titulo' => 'Revisamos Exclie contra la ley vigente',
                    'texto' => 'Comparamos el sistema con la nueva Ley de Protección de Datos Personales (marzo 2025), la reforma de salud digital de la Ley General de Salud (enero 2026) y las normas del expediente, radiología y laboratorio. Esto es lo que ya cambió.',
                    'puntos' => [],
                ],
                [
                    'audiencia' => 'todos',
                    'icono' => 'mdi-shield-lock-outline',
                    'titulo' => 'Más privacidad para tus pacientes',
                    'texto' => 'El paciente se queda con su información; tus notas clínicas siguen siendo tuyas.',
                    'puntos' => [
                        'Las notas SOAP nunca llegan al portal del paciente ni a su asistente de IA.',
                        'El paciente activa su portal con un enlace seguro que vence en 72 horas: ya no enviamos contraseñas por WhatsApp.',
                        'Aviso de privacidad actualizado a la ley 2025 y a la nueva autoridad (Secretaría Anticorrupción y Buen Gobierno).',
                    ],
                ],
                [
                    'audiencia' => 'todos',
                    'icono' => 'mdi-check-decagram-outline',
                    'titulo' => 'Resultados en los que puedes confiar',
                    'texto' => 'Solo mostramos lo que un médico o un análisis real respalda.',
                    'puntos' => [
                        'Bioseñales: retiramos la interpretación automática de prueba; solo aparece una evaluación cuando es real.',
                        'Radiología: solo el médico puede firmar un informe, y únicamente en el expediente correcto.',
                    ],
                ],
                [
                    'audiencia' => 'todos',
                    'icono' => 'mdi-account-key-outline',
                    'titulo' => 'Nuevo inicio de sesión y registro',
                    'texto' => 'Con la imagen de exclie.com y pidiendo solo lo necesario.',
                    'puntos' => [
                        'Al registrarte te explicamos para qué sirve cada dato; el teléfono y el precio de consulta son opcionales.',
                        'La pantalla de acceso con Google ya muestra la marca Exclie verificada.',
                    ],
                ],
                [
                    'audiencia' => 'firma',
                    'icono' => 'mdi-qrcode',
                    'titulo' => 'Receta firmada con tu e.firma del SAT',
                    'texto' => 'Válida ante farmacias, laboratorios y hospitales, que la verifican escaneando el QR.',
                    'puntos' => [
                        'Subes tu e.firma una sola vez; la abres con tu contraseña una vez al día.',
                        'Cada receta lleva folio, sello digital y QR; el paciente aparece solo con sus iniciales.',
                        'Una receta firmada no se edita: se cancela con motivo y la cancelación también queda firmada.',
                    ],
                    'accion' => ['texto' => 'Configurar mi e.firma', 'url' => '/v2/settings/efirma'],
                ],
                [
                    'audiencia' => 'sin_firma',
                    'icono' => 'mdi-qrcode',
                    'titulo' => 'Próximamente: receta firmada con e.firma',
                    'texto' => 'Estamos activando por etapas la receta con la e.firma del SAT y un QR que farmacias, laboratorios y hospitales pueden verificar. Te avisaremos cuando esté disponible en tu cuenta.',
                    'puntos' => [],
                ],
            ],
        ],
    ],
];
