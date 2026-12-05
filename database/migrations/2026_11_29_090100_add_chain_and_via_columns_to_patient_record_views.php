<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bitácora de lecturas del expediente (patient_record_views), 28-nov-2026. `via` y `tool`: quién leyó a nombre del
 * usuario cuando no fue la pantalla (residente, mip, doctor_virtual, mcp) y con qué herramienta; NULL es la pantalla.
 *
 * Columnas de la cadena de huellas (todas NULL; los renglones que ya existen no se tocan y la cadena arranca después de
 * ellos, ver bitacora_cadenas): chain_org_id (de qué cadena es: una por establecimiento, 0 = sin establecimiento),
 * chain_seq (su número en esa cadena), prev_hash y chain_hash. Un renglón nace sin sellar y se sella después del
 * commit (App\Domain\Clinical\Services\CadenaDeHuellas).
 * Índices: único (chain_org_id, chain_seq), para que dos renglones no tengan el mismo número en una cadena y para
 * recorrerla; y (chain_seq, id), para encontrar lo pendiente de sellar sin recorrer la tabla.
 *
 * Solo agrega. En MariaDB/MySQL las columnas van con ALGORITHM=INSTANT (si el motor no puede, INPLACE con LOCK=NONE) y
 * los índices con ALGORITHM=INPLACE, LOCK=NONE: en línea, sin bloquear lecturas ni escrituras; si no se puede así, la
 * sentencia falla en vez de bloquear. Cada ALTER espera a lo más 5 s el candado de metadatos (patrón de
 * 2026_11_28_190000) y falla limpio si no lo consigue; la migración es repetible.
 */
return new class extends Migration
{
    private const TABLE = 'patient_record_views';

    private const UNICO = 'patient_record_views_cadena_unq';

    private const PENDIENTES = 'patient_record_views_sin_sello_idx';

    private const METADATA_LOCK_WAIT_SECONDS = 5;

    public function up(): void
    {
        $mysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);

        if (! Schema::hasColumn(self::TABLE, 'chain_hash')) {
            if ($mysql) {
                $this->alterarEnLinea('ALTER TABLE '.self::TABLE.' ADD COLUMN via VARCHAR(30) NULL, ADD COLUMN tool VARCHAR(80) NULL, ADD COLUMN chain_org_id BIGINT UNSIGNED NULL, ADD COLUMN chain_seq BIGINT UNSIGNED NULL, ADD COLUMN prev_hash VARCHAR(64) NULL, ADD COLUMN chain_hash VARCHAR(64) NULL', true);
            } else {
                Schema::table(self::TABLE, function (Blueprint $table) {
                    $table->string('via', 30)->nullable();
                    $table->string('tool', 80)->nullable();
                    $table->unsignedBigInteger('chain_org_id')->nullable();
                    $table->unsignedBigInteger('chain_seq')->nullable();
                    $table->string('prev_hash', 64)->nullable();
                    $table->string('chain_hash', 64)->nullable();
                });
            }
        }

        if (! Schema::hasIndex(self::TABLE, self::UNICO)) {
            if ($mysql) {
                $this->alterarEnLinea('ALTER TABLE '.self::TABLE.' ADD UNIQUE INDEX '.self::UNICO.' (chain_org_id, chain_seq),'
                    .' ADD INDEX '.self::PENDIENTES.' (chain_seq, id)', false);
            } else {
                Schema::table(self::TABLE, function (Blueprint $table) {
                    $table->unique(['chain_org_id', 'chain_seq'], self::UNICO);
                    $table->index(['chain_seq', 'id'], self::PENDIENTES);
                });
            }
        }
    }

    /** Columnas: INSTANT y, si el motor no puede (1845/1846), INPLACE sin candado. Índices: INPLACE sin candado. */
    private function alterarEnLinea(string $alter, bool $columnas): void
    {
        DB::statement('SET SESSION lock_wait_timeout = '.self::METADATA_LOCK_WAIT_SECONDS);
        try {
            if (! $columnas) {
                DB::statement($alter.', ALGORITHM=INPLACE, LOCK=NONE');

                return;
            }
            try {
                DB::statement($alter.', ALGORITHM=INSTANT');
            } catch (\Illuminate\Database\QueryException $e) {
                // 1845/1846: el motor no puede hacerlo INSTANT; cualquier otro error (p. ej. 1205, candado) sube tal cual.
                if (! in_array((int) ($e->errorInfo[1] ?? 0), [1845, 1846], true)) {
                    throw $e;
                }
                DB::statement($alter.', ALGORITHM=INPLACE, LOCK=NONE');
            }
        } finally {
            DB::statement('SET SESSION lock_wait_timeout = DEFAULT');
        }
    }

    public function down(): void
    {
        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->dropUnique(self::UNICO);
            $table->dropIndex(self::PENDIENTES);
            $table->dropColumn(['via', 'tool', 'chain_org_id', 'chain_seq', 'prev_hash', 'chain_hash']);
        });
    }
};
