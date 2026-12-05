<?php

namespace App\Domain\Clinical\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Sustancias que el decreto del DOF 15-ene-2026 agregó al art. 245 de la Ley General de Salud (transitorio segundo,
 * vigentes desde el 14-jul-2026). El médico sigue eligiendo el grupo de la receta: aquí se reconoce la sustancia en el
 * texto del medicamento. Solo el tramadol propone grupo (III); las otras nueve solo avisan que están en el art. 245
 * (qué grupo proponerles lo decide el dueño).
 *
 * Los datos viven en resources/views/legal/sustancias-controladas-lgs-245.json, el mismo archivo que el formulario de
 * receta (resources/js/Utils/sustanciasControladas.js) importa al compilar: una sola fuente para la pantalla y la
 * impresión.
 */
final class ControlledSubstances
{
    /** En resources/views porque el despliegue copia esa carpeta al servidor; resources/js solo se compila. */
    public const DATA_FILE = 'views/legal/sustancias-controladas-lgs-245.json';

    /** Orden de rigor de los grupos de la receta: si un producto trae dos sustancias, gana el más estricto. */
    private const GROUP_ORDER = ['I' => 1, 'II' => 2, 'III' => 3, 'IV' => 4, 'V' => 5];

    /** Título del recuadro impreso; solo aparece si la hoja trae una de las sustancias del archivo de datos. */
    public const PRINT_TITLE = 'Medicamento controlado (reforma a la Ley General de Salud, DOF 15-ene-2026).';

    /** @var list<array<string, mixed>>|null */
    private static ?array $substances = null;

    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        if (self::$substances === null) {
            $data = json_decode((string) file_get_contents(resource_path(self::DATA_FILE)), true, flags: JSON_THROW_ON_ERROR);
            self::$substances = array_values($data['sustancias'] ?? []);
        }

        return self::$substances;
    }

    /**
     * Sustancias reconocidas en los textos (nombre comercial, genérico...). Coincidencia por palabra completa, sin
     * acentos ni mayúsculas: «Tramadol/Paracetamol» sí, «norpseudoefedrina» no cuenta como «pseudoefedrina».
     *
     * @return list<array<string, mixed>>
     */
    public static function detect(?string ...$texts): array
    {
        $haystack = ' '.self::normalize(implode(' ', array_filter($texts, fn ($t) => is_string($t) && $t !== ''))).' ';
        if (trim($haystack) === '') {
            return [];
        }

        return array_values(array_filter(self::all(), function (array $substance) use ($haystack): bool {
            foreach ($substance['terminos'] as $term) {
                if (str_contains($haystack, ' '.self::normalize($term).' ')) {
                    return true;
                }
            }

            return false;
        }));
    }

    /** Grupo de receta que se propone (hoy solo el del tramadol; el más estricto si hubiera varios), o null. */
    public static function proposedGroup(?string ...$texts): ?string
    {
        $groups = array_values(array_filter(array_map(fn (array $s) => $s['grupo'] ?? null, self::detect(...$texts))));
        if ($groups === []) {
            return null;
        }
        usort($groups, fn ($a, $b) => self::GROUP_ORDER[$a] <=> self::GROUP_ORDER[$b]);

        return $groups[0];
    }

    /**
     * Recuadro de una hoja de receta de un grupo controlado, solo si trae una de las sustancias del archivo de datos;
     * cualquier otra receta (benzodiacepinas, antibióticos, recetas anteriores) se imprime exactamente como antes.
     * Si el médico aceptó el grupo que se propone para la sustancia, va su leyenda con la regla de surtido; si eligió
     * otro grupo, solo se dice que la sustancia está en el art. 245 (se respeta su elección). Advierte si falta la cédula.
     *
     * @param  Collection<int, \App\Models\ConsultationPrescription>  $items
     * @return array{titulo: string, leyendas: list<string>, falta_cedula: bool}|null
     */
    public static function printNotice(?string $group, Collection $items, ?string $professionalLicense): ?array
    {
        if ($group === null || $group === '') {
            return null;
        }

        $leyendas = [];
        foreach ($items as $item) {
            $detected = self::detect((string) $item->medication, (string) ($item->medicationCatalog?->generic_name ?? ''));
            foreach ($detected as $substance) {
                $leyendas[$substance['clave']] = ($substance['grupo'] ?? null) === $group
                    ? $substance['leyenda']
                    : self::informativeLine($substance);
            }
        }
        if ($leyendas === []) {
            return null;
        }

        return [
            'titulo' => self::PRINT_TITLE,
            'leyendas' => array_values($leyendas),
            'falta_cedula' => trim((string) $professionalLicense) === '',
        ];
    }

    /** «Nicergolina: sustancia incluida en la fracción II del artículo 245 …», sin regla de surtido. */
    public static function informativeLine(array $substance): string
    {
        return "{$substance['nombre']}: sustancia incluida en la fracción {$substance['fraccion_245']} del artículo 245 de la "
            .'Ley General de Salud desde el 14 de julio de 2026.';
    }

    /**
     * Aviso para el Residente (regla 12) cuando su borrador de receta trae una de estas sustancias: el borrador no
     * lleva grupo, así que le pide decirlo al médico, que lo elige en la receta de la consulta.
     *
     * @param  iterable<array<string, mixed>>  $prescriptions
     */
    public static function draftWarning(iterable $prescriptions): string
    {
        $lines = [];
        foreach ($prescriptions as $rx) {
            $name = trim((string) ($rx['medication'] ?? ''));
            foreach (self::detect($name) as $substance) {
                $lines[$substance['clave']] = "- {$substance['nombre']} ({$name}): artículo 245, fracción {$substance['fraccion_245']}, "
                    .'de la Ley General de Salud desde el 14 de julio de 2026. '
                    .(($substance['grupo'] ?? null)
                        ? "Grupo de receta que se propone: {$substance['grupo']}. {$substance['regla_corta']}"
                        : 'Que el médico revise el grupo de la receta; Exclie no propone uno para esta sustancia.');
            }
        }
        if ($lines === []) {
            return '';
        }

        return "AVISO DE MEDICAMENTO CONTROLADO (díselo al médico; el grupo lo elige él en la receta de la consulta, el borrador no lo fija):\n"
            .implode("\n", $lines)."\n\n";
    }


    private static function normalize(string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($text))));
    }
}
