<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\QueryException;

/**
 * Copia de una QueryException sin los valores de la consulta. El mensaje de una QueryException pega los bindings en
 * el SQL («where `email` = medico@...»), y el manejador de excepciones lo escribe tal cual en el log. Esta copia
 * conserva el error del driver (SQLSTATE y texto), la conexión, el SQL con sus `?` y el código, sin los valores
 * (seguimiento 2 de la revisión de seguridad, 2026-11-25).
 *
 * La causa encadenada es la PDOException original, cuyo mensaje no lleva los bindings; la QueryException original no
 * se encadena, porque el log también escribe las excepciones previas.
 */
final class QueryExceptionWithoutBindings
{
    public static function from(QueryException $e): QueryException
    {
        $previous = $e->getPrevious() ?? new \PDOException('', 0);

        return new QueryException(
            $e->getConnectionName(),
            $e->getSql(),
            [],
            $previous,
            $e->getConnectionDetails(),
            $e->readWriteType,
            true,
        );
    }
}
