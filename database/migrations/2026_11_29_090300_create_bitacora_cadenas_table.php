<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Arranque y candados de la cadena de huellas de la bitácora (28-nov-2026).
 *
 * - Un renglón por tabla (`audit_logs`, `patient_record_views`, `consultation_versions`) deja constancia de hasta qué id
 *   había renglones cuando empezó la cadena y cuántos de ellos no son de la demo (los que ninguna limpieza puede
 *   llevarse; misma cuenta que CadenaDeHuellas::contarPrevios(), que la verificación repite cada día). Los anteriores no
 *   se reescriben. Todo renglón con id mayor, lo escriba el código nuevo o el anterior durante el despliegue, se sella.
 * - Un renglón por tabla y establecimiento («tabla:id», 0 = sin establecimiento) lo crea el sellador la primera vez:
 *   es el eslabón cero de esa cadena y su candado (FOR UPDATE SKIP LOCKED, en una transacción corta).
 *
 * Autosuficiente a propósito: el despliegue corre las migraciones ANTES de copiar el código nuevo, así que aquí no se
 * usa ninguna clase de la aplicación. La fórmula de la huella de arranque es la misma de
 * CadenaDeHuellas::huellaDeArranque() (la verificación la recalcula y avisa si no cuadra).
 *
 * Solo crea una tabla nueva e inserta tres renglones; el conteo de cada bitácora es una lectura consistente (sin
 * candados) y se limita a los id que ya existían.
 */
return new class extends Migration
{
    private const TABLAS = ['audit_logs', 'patient_record_views', 'consultation_versions'];

    public function up(): void
    {
        if (! Schema::hasTable('bitacora_cadenas')) {
            Schema::create('bitacora_cadenas', function (Blueprint $table) {
                $table->string('cadena', 60)->primary();
                $table->unsignedBigInteger('arranque_despues_de_id');
                $table->unsignedBigInteger('renglones_previos');
                $table->string('huella_arranque', 64);
                $table->dateTime('arrancada_at');
            });
        }

        foreach (self::TABLAS as $tabla) {
            if (DB::table('bitacora_cadenas')->where('cadena', $tabla)->exists()) {
                continue;
            }
            $hastaId = (int) DB::table($tabla)->max('id');
            $previos = $this->contarPrevios($tabla, $hastaId);
            $fecha = now()->format('Y-m-d H:i:s');

            DB::table('bitacora_cadenas')->insert([
                'cadena' => $tabla,
                'arranque_despues_de_id' => $hastaId,
                'renglones_previos' => $previos,
                'huella_arranque' => hash('sha256', "exclie-bitacora-v1\narranque\n{$tabla}\n{$hastaId}\n{$previos}\n{$fecha}"),
                'arrancada_at' => $fecha,
            ]);
        }
    }

    /** Copia de CadenaDeHuellas::contarPrevios(): en audit_logs todos; en las otras dos, sin los de establecimientos demo. */
    private function contarPrevios(string $tabla, int $hastaId): int
    {
        $demo = DB::table('organizations')->select('id')->where(fn ($w) => $w->where('slug', (string) config('demo.org_slug'))
            ->orWhere(fn ($x) => $x->where('slug', 'like', 'demo-%')
                ->whereExists(fn ($e) => $e->selectRaw('1')->from('demo_sessions')->whereColumn('demo_sessions.organization_id', 'organizations.id'))));

        if ($tabla === 'patient_record_views') {
            return DB::table('patient_record_views')->where('id', '<=', $hastaId)
                ->where(fn ($w) => $w->whereNull('organization_id')->orWhereNotIn('organization_id', $demo))->count();
        }
        if ($tabla === 'consultation_versions') {
            return DB::table('consultation_versions as v')->leftJoin('consultations as c', 'c.id', '=', 'v.consultation_id')
                ->where('v.id', '<=', $hastaId)->where(fn ($w) => $w->whereNull('c.organization_id')->orWhereNotIn('c.organization_id', $demo))->count();
        }

        return DB::table($tabla)->where('id', '<=', $hastaId)->count();
    }

    public function down(): void
    {
        Schema::dropIfExists('bitacora_cadenas');
    }
};
