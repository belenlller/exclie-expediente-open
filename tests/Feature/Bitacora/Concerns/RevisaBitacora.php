<?php

namespace Tests\Feature\Bitacora\Concerns;

use App\Domain\Clinical\Services\CadenaDeHuellas;
use Illuminate\Support\Facades\DB;

/** Afirmaciones comunes de las pruebas de bitácora: el renglón existe, está encadenado y no copia contenido. */
trait RevisaBitacora
{
    /** Un renglón nuevo de audit_logs con esa acción, encadenado; devuelve su contexto. */
    protected function assertAccionRegistrada(string $accion, int $actorId, array $contexto = [], ?string $noDebeContener = null): array
    {
        $r = DB::table('audit_logs')->where('action', $accion)->where('actor_user_id', $actorId)->orderByDesc('id')->first();
        $this->assertNotNull($r, "No quedó en audit_logs: {$accion}");
        $this->assertNotNull($r->chain_hash, "{$accion} quedó fuera de la cadena de huellas");
        $ctx = json_decode((string) $r->context, true) ?: [];
        foreach ($contexto as $k => $v) {
            $this->assertSame($v, $ctx[$k] ?? null, "{$accion}: contexto[{$k}]");
        }
        if ($noDebeContener !== null) {
            $this->assertStringNotContainsString($noDebeContener, (string) $r->context, "{$accion} copió contenido clínico");
        }
        $this->assertSame([], CadenaDeHuellas::verificar('audit_logs')['roturas']);

        return $ctx;
    }

    /** Un renglón nuevo de patient_record_views con esa acción para ese paciente y usuario, encadenado. */
    protected function assertLecturaRegistrada(string $accion, int $pacienteId, int $usuarioId, ?string $via = null, ?string $herramienta = null): void
    {
        $r = DB::table('patient_record_views')->where('action', $accion)->where('patient_id', $pacienteId)
            ->where('user_id', $usuarioId)->orderByDesc('id')->first();
        $this->assertNotNull($r, "No quedó en patient_record_views: {$accion}");
        $this->assertNotNull($r->chain_hash, "{$accion} quedó fuera de la cadena de huellas");
        $this->assertSame($via, $r->via, "{$accion}: via");
        $this->assertSame($herramienta, $r->tool, "{$accion}: herramienta");
        $this->assertSame([], CadenaDeHuellas::verificar('patient_record_views')['roturas']);
    }
}
