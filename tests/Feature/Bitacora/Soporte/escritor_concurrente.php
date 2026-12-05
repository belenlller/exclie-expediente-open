<?php

/*
 * Procesos aparte para las pruebas de concurrencia de la bitácora (BitacoraCadenaConcurrenteTest), contra la base de
 * pruebas que les pasa la prueba por el entorno. Datos ficticios. Modos:
 *   escribir <n> <salida> <diferido|transaccion> <escritor>   n renglones de audit_logs a la vez que otros procesos
 *   larga <segundos> <salida> <org>                           una transacción que registra y tarda (como un comando)
 *   preparar <k>                                              k establecimientos con médico, paciente y consulta (JSON)
 *   editar <n> <salida> <org> <usuario> <consulta> [espera]   n ediciones de consulta: versión + cambio + bitácora,
 *                                                             midiendo cada transacción (JSON con los ms)
 *   limpiar                                                   quita lo que estas pruebas dejaron confirmado
 */

use App\Domain\Clinical\Actions\RecordConsultationVersionAction;
use App\Domain\Clinical\Services\CadenaDeHuellas;
use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Models\AuditLog;
use App\Models\Consultation;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$modo = $argv[1] ?? '';
$raiz = dirname(__DIR__, 4);
require $raiz.'/vendor/autoload.php';
$app = require $raiz.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$esperarSalida = function (string $salida) {
    while (microtime(true) < (float) $salida) {
        usleep(1000);
    }
};
$prefijo = 'carga-bitacora-';

switch ($modo) {
    case 'escribir':
        [, , $n, $salida, $forma, $escritor] = $argv;
        $esperarSalida($salida);
        $t0 = microtime(true);
        for ($i = 0; $i < (int) $n; $i++) {
            $renglon = new AuditLog(['action' => 'prueba.concurrencia', 'entity_type' => 'Prueba', 'entity_id' => $i,
                'user_agent' => 'escritor '.$escritor, 'context' => ['escritor' => (int) $escritor, 'i' => $i]]);
            if ($forma === 'transaccion' && $i % 2 === 0) {
                DB::transaction(function () use ($renglon) {
                    CadenaDeHuellas::agregar($renglon, null);
                    usleep(random_int(0, 3000));
                });
            } else {
                CadenaDeHuellas::agregar($renglon, null);
            }
        }
        echo json_encode(['escritor' => (int) $escritor, 'ms' => round((microtime(true) - $t0) * 1000, 1)])."\n";
        break;

    case 'larga':
        [, , $segundos, $salida, $org] = $argv;
        $esperarSalida($salida);
        DB::transaction(function () use ($segundos, $org) {
            CadenaDeHuellas::agregar(new AuditLog(['organization_id' => ((int) $org) ?: null, 'action' => 'prueba.concurrencia',
                'entity_type' => 'Prueba', 'entity_id' => 0, 'user_agent' => 'larga']), (int) $org);
            usleep((int) ((float) $segundos * 1e6));
        });
        echo "ok larga\n";
        break;

    case 'preparar':
        $k = (int) ($argv[2] ?? 1);
        $out = [];
        for ($i = 0; $i < $k; $i++) {
            $org = DB::table('organizations')->insertGetId(['name' => 'Org carga', 'slug' => $prefijo.uniqid().$i, 'status' => 'active',
                'created_at' => now(), 'updated_at' => now()]);
            $u = User::factory()->create(['current_organization_id' => $org, 'is_active' => true]);
            $p = DB::table('patients')->insertGetId(['organization_id' => $org, 'public_id' => (string) Str::ulid(), 'first_name' => 'X',
                'paternal_last_name' => 'Y', 'sex' => 'F', 'is_multiple_birth' => 0, 'nationality' => 'Mexicana', 'preferred_language' => 'es',
                'created_by_user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
            $c = DB::table('consultations')->insertGetId(['organization_id' => $org, 'patient_id' => $p, 'created_by_user_id' => $u->id,
                'consulted_at' => now()->subHour(), 'plan' => 'Plan ficticio', 'created_at' => now(), 'updated_at' => now()]);
            $out[] = ['org' => $org, 'usuario' => $u->id, 'consulta' => $c];
        }
        echo json_encode($out)."\n";
        break;

    case 'editar':
        [, , $n, $salida, $org, $usuario, $consulta] = $argv;
        $espera = (float) ($argv[7] ?? 0);
        Auth::setUser(User::findOrFail((int) $usuario));
        $esperarSalida($salida);
        $ms = [];
        for ($i = 0; $i < (int) $n; $i++) {
            $t = microtime(true);
            DB::transaction(function () use ($consulta, $i, $espera) {
                $c = Consultation::withoutGlobalScopes()->findOrFail((int) $consulta);
                app(RecordConsultationVersionAction::class)->execute($c);
                $c->forceFill(['plan' => 'Plan ficticio '.$i])->save();
                ClinicalAuditLogger::logAs(Auth::user(), 'consultation.updated', $c, null, ['version' => $i]);
                if ($espera > 0 && $i === 0) {
                    usleep((int) ($espera * 1e6)); // una edición atorada
                }
            }, attempts: 3);
            $ms[] = round((microtime(true) - $t) * 1000, 1);
        }
        echo json_encode(['org' => (int) $org, 'ms' => $ms])."\n";
        break;

    case 'limpiar':
        $orgs = DB::table('organizations')->where('slug', 'like', $prefijo.'%')->pluck('id');
        $n = DB::table('audit_logs')->where('action', 'prueba.concurrencia')->delete();
        if ($orgs->isNotEmpty()) {
            $n += DB::table('audit_logs')->whereIn('chain_org_id', $orgs)->delete();
            DB::table('consultations')->whereIn('organization_id', $orgs)->delete();
            DB::table('patients')->whereIn('organization_id', $orgs)->delete();
            DB::table('users')->whereIn('current_organization_id', $orgs)->delete();
            DB::table('organizations')->whereIn('id', $orgs)->delete();
            foreach (array_keys(CadenaDeHuellas::COLUMNAS) as $t) {
                foreach ($orgs as $o) {
                    DB::table('bitacora_cadenas')->where('cadena', "{$t}:{$o}")->delete();
                }
            }
        }
        DB::table('bitacora_cadenas')->where('cadena', 'audit_logs:0')->delete();
        echo "limpios {$n}\n";
        break;

    default:
        fwrite(STDERR, "modo desconocido\n");
        exit(2);
}
