<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dermatomas pasa de vivir colgado de una consulta a vivir en el expediente
     * del paciente (mismo patrón que bioseñales):
     *  - la evaluación pertenece SIEMPRE a un paciente,
     *  - la consulta es OPCIONAL (el médico elige a cuál anclarla),
     *  - varias evaluaciones por paciente (evoluciones / nuevos hallazgos).
     * Además se agrega `ai_summary` para el "Resumen IA" de cada evaluación.
     */
    public function up(): void
    {
        Schema::table('dermatome_assessments', function (Blueprint $table) {
            $table->foreignId('patient_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->json('ai_summary')->nullable()->after('notes');
        });

        // Backfill: derivar el paciente de la consulta a la que colgaba.
        DB::statement('
            UPDATE dermatome_assessments da
            JOIN consultations c ON c.id = da.consultation_id
            SET da.patient_id = c.patient_id
            WHERE da.patient_id IS NULL
        ');

        // Huérfanas sin consulta válida: no deben existir, pero si las hay se
        // quedan fuera del NOT NULL para no romper el deploy.
        $huerfanas = DB::table('dermatome_assessments')->whereNull('patient_id')->count();
        if ($huerfanas === 0) {
            DB::statement('ALTER TABLE dermatome_assessments MODIFY patient_id BIGINT UNSIGNED NOT NULL');
        }

        // La consulta deja de ser obligatoria.
        DB::statement('ALTER TABLE dermatome_assessments MODIFY consultation_id BIGINT UNSIGNED NULL');

        Schema::table('dermatome_assessments', function (Blueprint $table) {
            $table->index(['patient_id', 'created_at'], 'da_patient_created_idx');
        });

        // Alta en el catálogo de especialidades: cada médico la activa desde
        // Configuración → Especialidades (mismo mecanismo que 'questionnaires').
        if (! DB::table('specialties')->where('code', 'dermatomes')->exists()) {
            DB::table('specialties')->insert([
                'code' => 'dermatomes',
                'name' => 'Dermatomas (mapa corporal)',
                'description' => 'Mapa corporal de dolor y sensibilidad por dermatoma, con trazo libre y marcas estructuradas.',
                'has_visual_module' => true,
                'is_enabled_default' => true,
                'sort_order' => 17,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('specialties')->where('code', 'dermatomes')->delete();

        Schema::table('dermatome_assessments', function (Blueprint $table) {
            $table->dropIndex('da_patient_created_idx');
            $table->dropConstrainedForeignId('patient_id');
            $table->dropColumn('ai_summary');
        });
    }
};
