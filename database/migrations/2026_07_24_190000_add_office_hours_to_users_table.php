<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Horario de consultorio por médico.
 *
 * Define el rango horario que la agenda muestra (slotMinTime/slotMaxTime de
 * FullCalendar). NULL = usar el default histórico 07:00–21:00.
 *
 * Se guarda como TIME en hora LOCAL del consultorio (no UTC): es una preferencia
 * de presentación de la agenda, no un instante en el tiempo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->time('office_hours_start')->nullable()->after('institution');
            $table->time('office_hours_end')->nullable()->after('office_hours_start');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['office_hours_start', 'office_hours_end']);
        });
    }
};
