<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            // 🔴 PRIORIDAD ALTA - Identificadores Fiscales y Seguridad Social
            $table->string('rfc', 13)->nullable()->after('curp')
                ->comment('RFC para facturación electrónica (CFDI 4.0)');

            $table->string('nss', 11)->nullable()->after('rfc')
                ->comment('Número de Seguro Social (IMSS/ISSSTE)');

            // 🔴 PRIORIDAD ALTA - Contacto de Emergencia
            $table->string('emergency_contact_name', 100)->nullable()->after('home_phone')
                ->comment('Nombre completo del contacto de emergencia');

            $table->string('emergency_phone', 20)->nullable()->after('emergency_contact_name')
                ->comment('Teléfono del contacto de emergencia');

            $table->string('emergency_contact_relationship', 50)->nullable()->after('emergency_phone')
                ->comment('Relación con el contacto (Padre, Madre, Esposo/a, Hijo/a, Hermano/a, Amigo/a, etc.)');

            // 🟡 PRIORIDAD MEDIA - Datos Demográficos Complementarios
            $table->string('birth_place', 100)->nullable()->after('birth_date')
                ->comment('Lugar de nacimiento (ciudad, municipio)');

            $table->string('nationality', 50)->default('Mexicana')->after('birth_place')
                ->comment('Nacionalidad del paciente');

            $table->string('preferred_language', 10)->default('es')->after('nationality')
                ->comment('Idioma preferido para comunicación (es=Español, en=Inglés, etc.)');

            // 🟢 PRIORIDAD BAJA - Datos Sociodemográficos
            $table->string('religion', 50)->nullable()->after('marital_status')
                ->comment('Religión del paciente (puede afectar decisiones médicas)');

            $table->string('education_level', 50)->nullable()->after('occupation')
                ->comment('Nivel de escolaridad (Primaria, Secundaria, Preparatoria, Licenciatura, etc.)');

            $table->string('ethnic_group', 50)->nullable()->after('education_level')
                ->comment('Grupo étnico (relevante para estudios epidemiológicos)');

            // 🟢 PRIORIDAD BAJA - Identificadores Adicionales
            $table->string('passport_number', 20)->nullable()->after('nss')
                ->comment('Número de pasaporte (para pacientes extranjeros)');

            // 🟢 PRIORIDAD BAJA - Datos Vitales
            $table->date('deceased_date')->nullable()->after('birth_place')
                ->comment('Fecha de defunción (si aplica)');

            $table->boolean('is_multiple_birth')->default(false)->after('deceased_date')
                ->comment('Indica si el paciente es producto de parto múltiple (gemelos, trillizos, etc.)');

            // Índices para optimizar búsquedas
            $table->index(['organization_id', 'rfc'], 'idx_patients_org_rfc');
            $table->index(['organization_id', 'nss'], 'idx_patients_org_nss');
            $table->index('emergency_phone', 'idx_patients_emergency_phone');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            // Eliminar índices primero
            $table->dropIndex('idx_patients_org_rfc');
            $table->dropIndex('idx_patients_org_nss');
            $table->dropIndex('idx_patients_emergency_phone');

            // Eliminar columnas
            $table->dropColumn([
                'rfc',
                'nss',
                'emergency_contact_name',
                'emergency_phone',
                'emergency_contact_relationship',
                'birth_place',
                'nationality',
                'preferred_language',
                'religion',
                'education_level',
                'ethnic_group',
                'passport_number',
                'deceased_date',
                'is_multiple_birth',
            ]);
        });
    }
};
