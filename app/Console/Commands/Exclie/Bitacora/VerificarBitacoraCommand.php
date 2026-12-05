<?php

namespace App\Console\Commands\Exclie\Bitacora;

use App\Domain\Clinical\Services\CadenaDeHuellas;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Verifica la cadena de huellas de la bitácora (NOM-024 6.6.1 y 6.6.2) y dice dónde se rompe. Solo lee.
 *
 * Por tabla y por establecimiento recorre la cadena en orden de número (chain_seq) y recalcula cada huella:
 * - `alterado`: el renglón ya no da su huella (se cambió algo de él);
 * - `eslabon`: no apunta al renglón anterior de su cadena;
 * - `hueco`: falta un número (se quitó un renglón o se pasó a otra cadena);
 * - `sin_sello`: un renglón posterior al arranque sigue sin sellar después de 15 minutos (el sellador corre cada
 *   minuto y no sella nada con más de 15 minutos: un renglón metido con fecha vieja se queda así), o perdió su sello;
 * - `fecha_futura`: created_at más allá de la hora actual (con 2 minutos de holgura);
 * - `fecha_decreciente`: el renglón es más viejo que uno anterior de su cadena por más de 17 minutos;
 * - `arranque_alterado` / `sin_arranque`: el eslabón cero no cuadra o no existe;
 * - `cadena_ajena`: el renglón está en una cadena que no es la de su establecimiento;
 * - `demo_indebida`: la cadena nació de la demo, pero su establecimiento ya no es demo o tiene otra cadena real;
 * - `previos_cambiados`: ya no cuadran los renglones anteriores al arranque fuera de la demo (se borró o se metió alguno);
 * - `cadena_vacia`: la cadena tiene arranque y se quedó sin renglones.
 * Las cadenas que nacieron de la demo se cuentan aparte y no se revisan (la condición se fija al nacer la cadena).
 *
 * Deja en el log del servidor el último número, id y huella de cada cadena (el ancla): compararlo con la corrida
 * siguiente muestra si se quitaron renglones del final, lo único que la cadena sola no detecta.
 *
 * Programado cada día (routes/console.php). Sale con 1 si hay alguna rotura, 0 si no.
 */
class VerificarBitacoraCommand extends Command
{
    protected $signature = 'exclie:bitacora:verificar
        {--tabla=* : audit_logs, patient_record_views o consultation_versions (por omisión, las tres)}
        {--max-roturas=20 : Detenerse al juntar estas roturas por tabla}';

    protected $description = 'Verifica la cadena de huellas de la bitácora y dice dónde se rompe (solo lee)';

    private const EXPLICA = [
        'alterado' => 'el renglón fue cambiado',
        'eslabon' => 'no apunta al renglón anterior de su cadena',
        'hueco' => 'falta un renglón antes de este (se quitó o se pasó a otra cadena)',
        'sin_sello' => 'sigue sin sellar (fecha vieja o sellador detenido) o perdió su sello',
        'fecha_futura' => 'su fecha está en el futuro',
        'fecha_decreciente' => 'su fecha es anterior a la de un renglón previo de su cadena',
        'arranque_alterado' => 'el renglón de arranque de la cadena fue cambiado',
        'sin_arranque' => 'no existe el renglón de arranque de la cadena',
        'cadena_ajena' => 'el renglón está en una cadena que no es la de su establecimiento',
        'demo_indebida' => 'la cadena nació de la demo, pero su establecimiento ya no lo es o tiene otra cadena real',
        'previos_cambiados' => 'cambió el número de renglones anteriores al arranque (fuera de la demo)',
        'cadena_vacia' => 'la cadena tiene arranque pero ya no tiene renglones (se borraron todos)',
    ];

    public function handle(): int
    {
        $tablas = $this->option('tabla') ?: array_keys(CadenaDeHuellas::COLUMNAS);
        $desconocidas = array_diff($tablas, array_keys(CadenaDeHuellas::COLUMNAS));
        if ($desconocidas) {
            $this->error('Tabla sin cadena: '.implode(', ', $desconocidas));

            return self::FAILURE;
        }

        $max = max(1, (int) $this->option('max-roturas'));
        $hayRoturas = false;
        $anclas = [];

        foreach ($tablas as $tabla) {
            $r = CadenaDeHuellas::verificar($tabla, $max);
            $hayRoturas = $hayRoturas || $r['roturas'] !== [];
            $anclas += $r['anclas'];

            $this->line('');
            $this->line("<options=bold>{$tabla}</>");
            if ($r['arranque']) {
                $a = $r['arranque'];
                $this->line("  arranque: {$a['fecha']}, después del id {$a['despues_de_id']}; renglones previos fuera de la demo {$a['renglones_previos']} (hoy {$a['previos_hoy']})");
            }
            $this->line("  cadenas revisadas: {$r['cadenas']}; renglones sellados: {$r['sellados']}");
            $this->line("  pendientes de sellar recientes: {$r['pendientes_recientes']}");
            $this->line("  cadenas omitidas (nacieron de la demo): {$r['omitidas']} ({$r['omitidos_renglones']} renglones)");
            foreach ($r['anclas'] as $cadena => $u) {
                $this->line("  último eslabón {$cadena}: ".($u ? "número {$u['seq']}, id {$u['id']}, huella {$u['huella']}" : 'ninguno'));
            }

            if ($r['roturas'] === []) {
                $this->info('  cadena íntegra');

                continue;
            }
            foreach ($r['roturas'] as $rotura) {
                $donde = $rotura['id'] !== null ? "id {$rotura['id']}" : 'arranque';
                $this->error("  ROTA en {$rotura['cadena']} {$donde}: {$rotura['tipo']} (".(self::EXPLICA[$rotura['tipo']] ?? '').')');
            }
        }

        Log::info('Bitácora: verificación de la cadena de huellas', ['roturas' => $hayRoturas, 'anclas' => $anclas]);

        return $hayRoturas ? self::FAILURE : self::SUCCESS;
    }
}
