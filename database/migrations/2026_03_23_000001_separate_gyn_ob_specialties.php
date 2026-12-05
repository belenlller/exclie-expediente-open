<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1a. Nuevas especialidades separadas
        DB::table('specialties')->upsert(
            [
                [
                    'code'              => 'gyn',
                    'name'              => 'Ginecología',
                    'has_visual_module' => false,
                    'is_enabled_default'=> true,
                    'sort_order'        => 1,
                    'created_at'        => now(),
                    'updated_at'        => now(),
                ],
                [
                    'code'              => 'ob',
                    'name'              => 'Obstetricia',
                    'has_visual_module' => true,
                    'is_enabled_default'=> true,
                    'sort_order'        => 2,
                    'created_at'        => now(),
                    'updated_at'        => now(),
                ],
            ],
            ['code'],
            ['name', 'has_visual_module', 'is_enabled_default', 'sort_order', 'updated_at']
        );

        // Mover gyn_ob legacy al final
        DB::table('specialties')
            ->where('code', 'gyn_ob')
            ->update(['sort_order' => 99, 'updated_at' => now()]);

        // Recalcular sort_order de las demás (peds=3, im_cardio=4, etc.)
        $offset = 3;
        $otherCodes = ['peds', 'im_cardio', 'trauma_ortho', 'gastro', 'derm', 'ent', 'oph', 'odont', 'psych', 'uro', 'nutrition_bariatric', 'plastic_surgery', 'neurology'];
        foreach ($otherCodes as $code) {
            DB::table('specialties')
                ->where('code', $code)
                ->update(['sort_order' => $offset++, 'updated_at' => now()]);
        }

        // 1b. Agregar 19 columnas a patient_antecedents
        Schema::table('patient_antecedents', function (Blueprint $table) {
            $table->unsignedTinyInteger('ivsa')->nullable()->after('abortos');
            $table->string('mpf', 100)->nullable()->after('ivsa');
            $table->boolean('ciclos_regulares')->nullable()->after('mpf');
            $table->unsignedTinyInteger('duracion_ciclo')->nullable()->after('ciclos_regulares');
            $table->unsignedTinyInteger('dias_sangrado')->nullable()->after('duracion_ciclo');
            $table->string('ritmo', 50)->nullable()->after('dias_sangrado');
            $table->string('dismenorrea', 20)->nullable()->after('ritmo');
            $table->string('lui', 255)->nullable()->after('dismenorrea');
            $table->unsignedTinyInteger('embarazos_ectopicos')->nullable()->after('lui');
            $table->date('fup')->nullable()->after('embarazos_ectopicos');
            $table->date('fuc')->nullable()->after('fup');
            $table->string('causa_cesarea', 255)->nullable()->after('fuc');
            $table->date('fua')->nullable()->after('causa_cesarea');
            $table->boolean('lactancia')->nullable()->after('fua');
            $table->string('tiempo_lactancia', 100)->nullable()->after('lactancia');
            $table->date('pap_fecha')->nullable()->after('tiempo_lactancia');
            $table->string('pap_resultado', 255)->nullable()->after('pap_fecha');
            $table->date('mamografia_fecha')->nullable()->after('pap_resultado');
            $table->string('mamografia_resultado', 255)->nullable()->after('mamografia_fecha');
            $table->text('notas_ginecologicas')->nullable()->after('mamografia_resultado');
        });
    }

    public function down(): void
    {
        Schema::table('patient_antecedents', function (Blueprint $table) {
            $table->dropColumn([
                'ivsa', 'mpf', 'ciclos_regulares', 'duracion_ciclo', 'dias_sangrado',
                'ritmo', 'dismenorrea', 'lui', 'embarazos_ectopicos',
                'fup', 'fuc', 'causa_cesarea', 'fua',
                'lactancia', 'tiempo_lactancia',
                'pap_fecha', 'pap_resultado', 'mamografia_fecha', 'mamografia_resultado',
                'notas_ginecologicas',
            ]);
        });

        // Restaurar sort_order de gyn_ob
        DB::table('specialties')
            ->where('code', 'gyn_ob')
            ->update(['sort_order' => 1]);

        // Eliminar especialidades nuevas
        DB::table('specialties')->whereIn('code', ['gyn', 'ob'])->delete();
    }
};
