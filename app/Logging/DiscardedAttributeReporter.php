<?php

namespace App\Logging;

use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * Manejador de descartes silenciosos de Eloquent EN PRODUCCIÓN (H-017, familia H-012).
 *
 * Fuera de PROD, `Model::preventSilentlyDiscardingAttributes()` lanza y la suite
 * caza el `update([...])` que responde éxito sin guardar nada. En PROD no se puede
 * lanzar (tumbaría flujos de médicos con descartes aún no cazados), pero tampoco
 * queremos seguir a ciegas: este manejador deja un `Log::warning` con el modelo y
 * los NOMBRES de los atributos descartados — nunca sus valores (PHI) — y la
 * petición sigue igual que antes.
 *
 * Única excepción: un modelo totalmente guardado (`$guarded = ['*']` sin
 * `$fillable`) ya lanzaba MassAssignmentException sin manejador registrado;
 * se sigue lanzando para no cambiar ese comportamiento.
 *
 * Cada combinación modelo+atributos se registra una vez por proceso (los workers
 * de PHP-FPM viven muchas peticiones) para no inundar `laravel.log`.
 */
final class DiscardedAttributeReporter
{
    private const MAX_DISTINCT = 500;

    /** @var array<string, true> */
    private static array $reported = [];

    /**
     * @param  array<int, string>  $keys
     */
    public function __invoke(Model $model, array $keys): void
    {
        if ($model->totallyGuarded()) {
            throw new MassAssignmentException(sprintf(
                'Add [%s] to fillable property to allow mass assignment on [%s].',
                implode(', ', $keys),
                get_class($model)
            ));
        }

        $keys = array_values(array_map('strval', $keys));
        sort($keys);
        $signature = get_class($model).'|'.implode(',', $keys);

        if (isset(self::$reported[$signature]) || count(self::$reported) >= self::MAX_DISTINCT) {
            return;
        }
        self::$reported[$signature] = true;

        Log::warning('eloquent.discarded_attributes', [
            'model' => get_class($model),
            'attributes' => $keys,
        ]);
    }

    public static function flush(): void
    {
        self::$reported = [];
    }
}
