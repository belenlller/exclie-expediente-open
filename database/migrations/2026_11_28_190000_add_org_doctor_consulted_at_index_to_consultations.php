<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Índice del tablero de inicio (28-nov-2026): las consultas de un médico en un establecimiento por fecha.
 *
 * Sin él, contar las consultas de un médico en un periodo solo puede ir por (organization_id, consulted_at) y leer las
 * filas de todos los médicos del establecimiento.
 *
 * Solo agrega un índice. `consultations` tiene unas 520 mil filas en producción: en MariaDB/MySQL se crea en línea
 * (ALGORITHM=INPLACE, LOCK=NONE), sin bloquear lecturas ni escrituras; si el motor no pudiera hacerlo así, la
 * sentencia falla en lugar de bloquear la tabla.
 *
 * El ALTER sí necesita un momento el candado de metadatos de la tabla, al empezar y al terminar. Si hay una
 * transacción abierta sobre `consultations` (un respaldo, un reporte largo), el ALTER lo espera y, mientras espera,
 * toda lectura nueva de consultas se forma detrás de él. El valor del servidor es de 86400 s; aquí se le pone un tope
 * de 5 s a esta sesión: si no consigue el candado, falla limpio (error 1205), sin índice a medias ni fila en
 * `migrations`, y la migración se repite en otro momento.
 */
return new class extends Migration
{
    private const INDEX = 'consultations_org_doctor_at_idx';

    /** Segundos que el ALTER puede esperar el candado de metadatos antes de rendirse. */
    private const METADATA_LOCK_WAIT_SECONDS = 5;

    public function up(): void
    {
        if (Schema::hasIndex('consultations', self::INDEX)) {
            return;
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('SET SESSION lock_wait_timeout = '.self::METADATA_LOCK_WAIT_SECONDS);
            try {
                DB::statement('ALTER TABLE consultations ADD INDEX '.self::INDEX
                    .' (organization_id, doctor_id, consulted_at), ALGORITHM=INPLACE, LOCK=NONE');
            } finally {
                // De vuelta al valor del servidor para lo que corra después en esta conexión.
                DB::statement('SET SESSION lock_wait_timeout = DEFAULT');
            }

            return;
        }

        Schema::table('consultations', function (Blueprint $table) {
            $table->index(['organization_id', 'doctor_id', 'consulted_at'], self::INDEX);
        });
    }

    public function down(): void
    {
        Schema::table('consultations', function (Blueprint $table) {
            $table->dropIndex(self::INDEX);
        });
    }
};
