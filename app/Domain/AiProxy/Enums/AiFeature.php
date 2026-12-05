<?php

declare(strict_types=1);

namespace App\Domain\AiProxy\Enums;

enum AiFeature: string
{
    // --- Clínicos ---
    case DIAGNOSTICO = 'diagnostico_ia';
    case DRUG_INTERACTION = 'drug_interaction';
    case RESUMEN_CLINICO = 'resumen_clinico';
    case TRANSCRIPCION = 'transcripcion';
    case DICTADO_VOZ = 'dictado_voz';
    case INTERPRETACION_IMAGEN = 'interpretacion_imagen';
    case CHAT_MEDICO = 'chat_medico';
    case SOAP_GENERATOR = 'soap_generator';

    // --- Administrativos ---
    case TRADUCCION = 'traduccion';
    case REPORTE_GENERADOR = 'reporte_generador';

    // --- Nutrición ---
    case NUTRICION_IA = 'nutricion_ia';
    case IMAGEN_GENERACION = 'imagen_generacion';

    // --- Laboratorio ---
    case LAB_SUMMARY = 'lab_summary';

    // --- Informes Aseguradoras ---
    case INFORME_ASEGURADORA = 'informe_aseguradora';

    // --- Portal Paciente ---
    case EXPLICACION_PACIENTE = 'explicacion_paciente';

    /**
     * Modelo recomendado por defecto para cada feature.
     * El controller puede sobreescribir esto.
     */
    public function defaultModelSlug(): string
    {
        return match ($this) {
            // Razonamiento clínico profundo → Gemini 3.1 Pro
            self::DIAGNOSTICO,
            self::RESUMEN_CLINICO,
            self::CHAT_MEDICO,
            self::SOAP_GENERATOR,
            self::INTERPRETACION_IMAGEN,
            self::INFORME_ASEGURADORA => 'gemini-3.1-pro-preview',

            // Alto volumen / respuesta rápida → Gemini 3.8 Flash
            self::DRUG_INTERACTION,
            self::TRADUCCION,
            self::EXPLICACION_PACIENTE,
            self::TRANSCRIPCION,
            self::DICTADO_VOZ,
            self::REPORTE_GENERADOR,
            self::NUTRICION_IA,
            self::LAB_SUMMARY => 'gemini-3.8-flash',

            // Generación de imágenes
            self::IMAGEN_GENERACION => 'imagen-4.0',
        };
    }

    /**
     * Descripción legible para el usuario.
     */
    public function label(): string
    {
        return match ($this) {
            self::DIAGNOSTICO => 'Sugerencia diagnóstica IA',
            self::DRUG_INTERACTION => 'Verificación de interacciones',
            self::RESUMEN_CLINICO => 'Resumen clínico',
            self::TRANSCRIPCION => 'Transcripción de audio',
            self::DICTADO_VOZ => 'Dictado por voz',
            self::INTERPRETACION_IMAGEN => 'Interpretación de imagen',
            self::CHAT_MEDICO => 'Asistente médico',
            self::SOAP_GENERATOR => 'Generador SOAP',
            self::TRADUCCION => 'Traducción',
            self::REPORTE_GENERADOR => 'Generador de reportes',
            self::NUTRICION_IA => 'Nutrición IA (recetas y planes)',
            self::IMAGEN_GENERACION => 'Generación de imágenes',
            self::LAB_SUMMARY => 'Resumen de laboratorio',
            self::EXPLICACION_PACIENTE => 'Explicación para paciente',
            self::INFORME_ASEGURADORA => 'Informe médico para aseguradora',
        };
    }
}
