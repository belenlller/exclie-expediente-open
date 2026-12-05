<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Sinónimos comunes que los médicos mexicanos buscan pero
     * no existen literalmente en el catálogo CIE-10.
     * type=SINONIMO, organization_id=null (global).
     */
    public function up(): void
    {
        $synonyms = [
            // Dolor de espalda
            ['code' => 'M54.5', 'description' => 'LUMBALGIA'],
            ['code' => 'M54.5', 'description' => 'DOLOR LUMBAR'],
            ['code' => 'M54.5', 'description' => 'DOLOR DE ESPALDA BAJA'],
            ['code' => 'M54.2', 'description' => 'DOLOR DE CUELLO'],
            ['code' => 'M54.2', 'description' => 'DOLOR CERVICAL'],
            // Cefalea
            ['code' => 'R51', 'description' => 'DOLOR DE CABEZA'],
            ['code' => 'R51', 'description' => 'CEFALEA'],
            ['code' => 'G43', 'description' => 'MIGRAÑA'],
            ['code' => 'G43', 'description' => 'JAQUECA'],
            // Respiratorias
            ['code' => 'J06.9', 'description' => 'GRIPA'],
            ['code' => 'J06.9', 'description' => 'GRIPE'],
            ['code' => 'J06.9', 'description' => 'RESFRIADO'],
            ['code' => 'J06.9', 'description' => 'CATARRO'],
            ['code' => 'J06.9', 'description' => 'INFECCION RESPIRATORIA'],
            ['code' => 'J02.9', 'description' => 'FARINGITIS'],
            ['code' => 'J02.9', 'description' => 'DOLOR DE GARGANTA'],
            ['code' => 'J20.9', 'description' => 'BRONQUITIS'],
            // Crónicas
            ['code' => 'E11', 'description' => 'DIABETES'],
            ['code' => 'E11', 'description' => 'DIABETES TIPO 2'],
            ['code' => 'E11', 'description' => 'DIABETES MELLITUS'],
            ['code' => 'I10', 'description' => 'HIPERTENSION'],
            ['code' => 'I10', 'description' => 'PRESION ALTA'],
            ['code' => 'I10', 'description' => 'HIPERTENSION ARTERIAL'],
            ['code' => 'E78.0', 'description' => 'COLESTEROL ALTO'],
            ['code' => 'E78.0', 'description' => 'HIPERCOLESTEROLEMIA'],
            ['code' => 'E66', 'description' => 'OBESIDAD'],
            ['code' => 'E66', 'description' => 'SOBREPESO'],
            // Gastrointestinales
            ['code' => 'K30', 'description' => 'GASTRITIS'],
            ['code' => 'K30', 'description' => 'INDIGESTION'],
            ['code' => 'K21', 'description' => 'REFLUJO'],
            ['code' => 'K21', 'description' => 'ACIDEZ'],
            ['code' => 'K59.0', 'description' => 'ESTREÑIMIENTO'],
            ['code' => 'A09', 'description' => 'DIARREA'],
            // Musculoesqueléticas
            ['code' => 'M79.3', 'description' => 'FASCITIS PLANTAR'],
            ['code' => 'M79.3', 'description' => 'DOLOR DE TALON'],
            ['code' => 'M25.5', 'description' => 'DOLOR DE RODILLA'],
            ['code' => 'M75.1', 'description' => 'DOLOR DE HOMBRO'],
            // Urinarias
            ['code' => 'N39.0', 'description' => 'INFECCION URINARIA'],
            ['code' => 'N39.0', 'description' => 'INFECCION DE VIAS URINARIAS'],
            // Salud mental
            ['code' => 'F41.1', 'description' => 'ANSIEDAD'],
            ['code' => 'F32', 'description' => 'DEPRESION'],
            ['code' => 'G47.0', 'description' => 'INSOMNIO'],
            // Dermatológicas
            ['code' => 'L30.9', 'description' => 'DERMATITIS'],
            ['code' => 'B35', 'description' => 'HONGOS'],
            ['code' => 'L70', 'description' => 'ACNE'],
            // Alergias
            ['code' => 'J30.4', 'description' => 'RINITIS ALERGICA'],
            ['code' => 'J30.4', 'description' => 'ALERGIA NASAL'],
            ['code' => 'L50', 'description' => 'URTICARIA'],
            ['code' => 'H10.1', 'description' => 'CONJUNTIVITIS ALERGICA'],
        ];

        $now = now();
        foreach ($synonyms as $synonym) {
            DB::table('medical_catalogs')->insertOrIgnore([
                'code' => $synonym['code'],
                'description' => $synonym['description'],
                'type' => 'SINONIMO',
                'organization_id' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('medical_catalogs')
            ->where('type', 'SINONIMO')
            ->whereNull('organization_id')
            ->delete();
    }
};
