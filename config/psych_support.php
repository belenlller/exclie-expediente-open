<?php

/*
|--------------------------------------------------------------------------
| Acompañamiento psicológico del paciente
|--------------------------------------------------------------------------
| Líneas de ayuda POR PAÍS (i18n desde el día 1: nada hardcodeado en código
| ni en prompts). El mensaje de contención es ESTÁTICO a propósito: se
| muestra aunque la IA falle o Vertex bloquee la respuesta.
*/

return [

    'default_country' => 'MX',

    // Versión vigente del consentimiento del módulo psicológico. Al cambiar
    // el texto legal, subir la versión: los pacientes re-consienten.
    'consent_version' => '2026-07-12',

    // Piloto: SOLO estos patient_ids ven y pueden usar el Acompañante.
    // Lista vacía = módulo APAGADO para todos (seguro por defecto).
    // Ej. en .env: ACOMPANANTE_PILOT_IDS=215668 o "215668,301422".
    'pilot_patient_ids' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('ACOMPANANTE_PILOT_IDS', ''))
    ))),

    'helplines' => [
        'MX' => [
            ['name' => 'Línea de la Vida', 'phone' => '800 911 2000', 'available' => '24 horas, todos los días'],
            ['name' => 'SAPTEL',           'phone' => '55 5259 8121', 'available' => '24 horas, todos los días'],
            ['name' => 'Emergencias',      'phone' => '911',          'available' => 'Riesgo inmediato'],
        ],
        // Corea (verificadas 2026-07-13; PLAN_ASIA §3)
        'KR' => [
            ['name' => '자살예방상담전화', 'phone' => '109', 'available' => '24시간, 무료'],
            ['name' => 'Lifeline Korea', 'phone' => '1588 9191', 'available' => '24시간'],
            ['name' => '다누리 콜센터 (multilingüe)', 'phone' => '1577 1366', 'available' => '24시간'],
        ],
        // Japón (verificadas 2026-07-13; PLAN_ASIA §3)
        'JP' => [
            ['name' => 'よりそいホットライン', 'phone' => '0120 279 338', 'available' => '24時間・無料'],
            ['name' => 'いのちSOS', 'phone' => '0120 061 338', 'available' => '24時間'],
            ['name' => 'いのちの電話', 'phone' => '0570 783 556', 'available' => '毎日'],
        ],
        // Respaldo si el paciente está fuera de su país.
        'INTL' => [
            ['name' => 'Find a Helpline', 'url' => 'https://findahelpline.com', 'available' => 'Directorio internacional'],
        ],
    ],

    // Clasificador IA de riesgo (Haiku): SEGUNDA capa, complementa a la
    // CrisisGate determinista — nunca la sustituye. Solo puede SUBIR el
    // nivel, jamás bajarlo. Si falla, no pasa nada (fail-open al gate).
    // Créditos Exclie del paciente: costo PLANO por mensaje (no por token) para
    // que 500 créditos rindan en pláticas largas. Crisis no cobra; elevado sí.
    'credit_cost_per_message' => (float) env('ACOMPANANTE_CREDIT_PER_MSG', 1),

    'classifier_enabled' => (bool) env('ACOMPANANTE_CLASSIFIER', true),
    'classifier_model' => env('ACOMPANANTE_CLASSIFIER_MODEL', 'claude-haiku-4-5'),

    // País de líneas por idioma del usuario cuando su región no tiene
    // catálogo propio (piloto). La región explícita del usuario SIEMPRE gana.
    'language_country' => ['es' => 'MX', 'ko' => 'KR', 'ja' => 'JP', 'en' => 'MX', 'fr' => 'MX'],

    // Se muestra SIN IA cuando la compuerta detecta crisis o cuando el
    // modelo falla/bloquea en una sesión psicológica. Nunca un error ni
    // silencio frente a un paciente en riesgo. POR IDIOMA (postura regional).
    'containment_messages' => [
        'es' => 'Gracias por confiar esto aquí; lo que sientes importa y no tienes '
            .'que cargarlo en silencio. Yo soy un acompañante digital y tengo límites, pero hay '
            .'personas preparadas para escucharte en este momento, de forma gratuita y confidencial. '
            .'Por favor llama ahora a una de estas líneas — están para ti las 24 horas.',
        'ko' => '이곳에 마음을 털어놓아 주셔서 감사합니다. 지금 느끼시는 것은 소중하고, 혼자 '
            .'짊어지지 않으셔도 됩니다. 저는 디지털 동반자라서 한계가 있지만, 바로 지금 당신의 '
            .'이야기를 들어줄 준비가 된 분들이 있습니다 — 무료이며 비밀이 보장됩니다. '
            .'지금 아래 번호로 전화해 주세요. 24시간 당신을 위해 열려 있습니다.',
        'ja' => 'ここで気持ちを打ち明けてくださって、ありがとうございます。あなたが感じていることは大切で、'
            .'ひとりで抱え込む必要はありません。私はデジタルの同伴者で限界がありますが、今この瞬間、'
            .'あなたの話を聴く準備ができている人たちがいます — 無料で、秘密は守られます。'
            .'どうか今、下の窓口に電話してください。24時間、あなたのために開いています。',
        'en' => 'Thank you for trusting this here; what you feel matters and you don\'t have to '
            .'carry it in silence. I\'m a digital companion and I have limits, but there are people '
            .'ready to listen to you right now, free and confidential. '
            .'Please call one of these lines now — they are there for you 24 hours.',
    ],
    'containment_message' => 'Gracias por confiar esto aquí; lo que sientes importa y no tienes '
        .'que cargarlo en silencio. Yo soy un acompañante digital y tengo límites, pero hay '
        .'personas preparadas para escucharte en este momento, de forma gratuita y confidencial. '
        .'Por favor llama ahora a una de estas líneas — están para ti las 24 horas.',

    // Disclaimer corto que la UI muestra de forma PERSISTENTE en el chat
    // psicológico (no es un pop-up descartable).
    'disclaimer' => 'Este es un espacio de acompañamiento. No es terapia, no hay un psicólogo '
        .'leyendo en tiempo real y no sustituye ayuda profesional. Si estás en peligro, llama '
        .'a la Línea de la Vida (800 911 2000) o al 911.',
];
