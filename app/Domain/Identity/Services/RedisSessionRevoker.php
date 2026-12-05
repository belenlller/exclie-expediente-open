<?php

namespace App\Domain\Identity\Services;

use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Redis\Connections\PredisConnection;
use Illuminate\Support\Facades\Redis;

/**
 * Cierra todas las sesiones de un usuario cuando SESSION_DRIVER=redis.
 *
 * Laravel guarda la sesión Redis como una entrada del store de caché
 * (SessionManager::createRedisDriver → CacheBasedSessionHandler):
 *   llave = prefijo de la conexión + prefijo del store + id de 40 caracteres
 *   valor = serialize(serialize($atributos))  (el store serializa la cadena de la sesión)
 * y usa la conexión `session.connection` (null = la conexión por omisión).
 *
 * El barrido anterior (UserController::forceLogout, hasta 2026-11-08) tronaba con
 * phpredis: iteraba el resultado de scan() como si fuera la lista de llaves (es
 * [cursor, llaves] o false), pasaba las opciones en mayúsculas (Laravel solo lee
 * `match`/`count`) y buscaba el patrón `*session*`, que no coincide con esas llaves.
 * Resultado: HTTP 500 «No se pudieron cerrar las sesiones» en PROD.
 *
 * El recorrido del cursor sigue el patrón de Illuminate\Cache\RedisStore::currentTags().
 */
class RedisSessionRevoker
{
    private const SESSION_ID_LENGTH = 40;

    /**
     * @return int número de sesiones borradas
     */
    public function revokeFor(int $userId, int $chunkSize = 500): int
    {
        $connection = Redis::connection(config('session.connection'));

        $connectionPrefix = match (true) {
            $connection instanceof PhpRedisConnection => (string) $connection->_prefix(''),
            $connection instanceof PredisConnection => (string) ($connection->getOptions()->prefix ?: ''),
            default => '',
        };

        $defaultCursor = match (true) {
            $connection instanceof PhpRedisConnection && version_compare((string) phpversion('redis'), '6.1.0', '>=') => null,
            default => '0',
        };

        $pattern = $connectionPrefix.$this->storePrefix().str_repeat('?', self::SESSION_ID_LENGTH);

        $killed = 0;
        $cursor = $defaultCursor;

        do {
            $scan = $connection->scan($cursor, ['match' => $pattern, 'count' => $chunkSize]);

            if (! is_array($scan) || count($scan) < 2) {
                break;
            }

            [$cursor, $keys] = $scan;

            if (! is_array($keys)) {
                break;
            }

            foreach (array_unique($keys) as $fullKey) {
                // scan() devuelve la llave con el prefijo de la conexión; get/del lo vuelven a poner.
                $key = $connectionPrefix !== '' && str_starts_with($fullKey, $connectionPrefix)
                    ? substr($fullKey, strlen($connectionPrefix))
                    : $fullKey;

                if ($this->sessionUserId($connection->get($key)) === $userId) {
                    $connection->del($key);
                    $killed++;
                }
            }
        } while ((string) $cursor !== (string) $defaultCursor);

        return $killed;
    }

    /** Prefijo que SessionManager le pone al store de la sesión. */
    private function storePrefix(): string
    {
        if ($prefix = config('session.prefix')) {
            return (string) $prefix;
        }

        $store = config('session.store') ?: 'redis';

        return (string) (config("cache.stores.{$store}.prefix") ?? config('cache.prefix', ''));
    }

    /** id del usuario autenticado en la sesión, o null si el valor no es una sesión. */
    private function sessionUserId(mixed $raw): ?int
    {
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $value = @unserialize($raw, ['allowed_classes' => false]);

        // Capa del store de caché: el valor es la cadena serializada de la sesión.
        if (is_string($value)) {
            $value = @unserialize($value, ['allowed_classes' => false]);
        }

        // Forma con `payload` en base64 (driver database), por si un store la usa.
        if (is_array($value) && isset($value['payload']) && is_string($value['payload'])) {
            $value = @unserialize((string) base64_decode($value['payload'], true), ['allowed_classes' => false]);
        }

        if (! is_array($value)) {
            return null;
        }

        foreach ($value as $name => $id) {
            if (is_string($name) && str_starts_with($name, 'login_web_')) {
                return is_numeric($id) ? (int) $id : null;
            }
        }

        return null;
    }
}
