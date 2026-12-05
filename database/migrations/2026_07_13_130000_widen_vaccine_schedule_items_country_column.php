<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fix: vaccine_schedule_items.country era CHAR(2), pero VaccineScheduleSeeder
     * inserta 'INTL' (4 chars) para el ítem COVID-19 transversal. En MariaDB
     * strict mode eso truncaba con SQLSTATE 22001 y abortaba el seed completo,
     * dejando is_covid=true SIN NINGÚN registro en ningún país. Encontrado al
     * integrar el portal web de vacunas (2026-07-13/14).
     *
     * doctrine/dbal no está instalado (Schema::table()->change() no
     * disponible en este proyecto) → ALTER TABLE crudo.
     */
    public function up(): void
    {
        if (! Schema::hasTable('vaccine_schedule_items')) {
            return;
        }

        DB::statement('ALTER TABLE vaccine_schedule_items MODIFY country VARCHAR(4) NOT NULL');
    }

    public function down(): void
    {
        if (! Schema::hasTable('vaccine_schedule_items')) {
            return;
        }

        DB::statement('ALTER TABLE vaccine_schedule_items MODIFY country CHAR(2) NOT NULL');
    }
};
