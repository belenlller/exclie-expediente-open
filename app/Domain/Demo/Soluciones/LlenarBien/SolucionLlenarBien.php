<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\LlenarBien;

use App\Domain\Demo\Soluciones\CatalogoDeSoluciones;
use App\Domain\Demo\Soluciones\SolucionDeMuestra;
use Illuminate\Validation\Rule;

/**
 * Pestaña «llenar bien»: la misma captura en dos pantallas, y una propuesta de incentivos. Lo que el visitante teclea en las pantallas
 * se queda en su navegador (`public/demo-japon/llenar-bien/`, el único script de estas páginas): no llega aquí ni se guarda. Aquí solo
 * se recalcula el ejemplo de los incentivos (`Rewards`). Casi todo se copia de la pieza `llenar-bien` con su `export.sh`.
 */
final class SolucionLlenarBien implements SolucionDeMuestra
{
    private const DATOS = 'demo-japon/llenar-bien/';

    private const NAVEGADOR = 'demo-japon/llenar-bien/';

    public function vista(): string
    {
        return 'demo-japon.soluciones.llenar-bien';
    }

    public function reglas(): array
    {
        return [
            'vista' => ['nullable', 'string', 'in:probar,ganan'],
            'quitar' => ['nullable', 'string', Rule::in(Rewards::RULES)],
            'llenados' => ['nullable', 'string', 'regex:/^\d{1,3}$/D', 'integer', 'between:'.implode(',', Rewards::FILLED)],
            'bien' => ['nullable', 'string', 'regex:/^\d{1,2}$/D', 'integer', 'between:0,'.Rewards::REVIEWED],
        ];
    }

    public function datos(array $entrada, string $idioma): array
    {
        $llenados = (int) ($entrada['llenados'] ?? 140);
        $bien = (int) ($entrada['bien'] ?? 8);
        $sin = $entrada['quitar'] ?? null;

        return [
            'view' => $entrada['vista'] ?? 'probar', 'run' => self::medicion(), 'cases' => self::json('cases.json'),
            'texts' => (array) trans(CatalogoDeSoluciones::textos('llenar-bien'), [], $idioma), 'hidden' => [],
            'filled' => $llenados, 'right' => $bien, 'rule' => $sin, 'month' => Rewards::month($llenados, $bien, $sin),
            'script' => self::script(),
        ];
    }

    /** Lo que midió el guion de la pieza (`npm run measure`), sin personas. */
    public static function medicion(): array
    {
        return self::json('measure.json');
    }

    /** Dirección del script, del mismo sitio; la versión sale del contenido para que nadie se quede con uno viejo. */
    private static function script(): string
    {
        $archivos = array_map(fn (string $a): string => (string) file_get_contents(public_path(self::NAVEGADOR.$a)), ['ui.js', 'core.js']);

        return '/'.self::NAVEGADOR.'ui.js?v='.substr(hash('sha256', implode('', $archivos)), 0, 10);
    }

    private static function json(string $archivo): array
    {
        return json_decode((string) file_get_contents(resource_path(self::DATOS.$archivo)), true, 32, JSON_THROW_ON_ERROR);
    }
}
