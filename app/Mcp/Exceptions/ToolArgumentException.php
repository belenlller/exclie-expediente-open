<?php

namespace App\Mcp\Exceptions;

use InvalidArgumentException;

/**
 * Argumento de una herramienta MCP que falta, no es del tipo esperado o está fuera de rango. Su mensaje se escribe
 * nombrando el campo y el rango, nunca el valor recibido, así que puede ir al cliente y a la bitácora sin contenido
 * clínico (AuditsToolUsage::toolFailure).
 */
final class ToolArgumentException extends InvalidArgumentException
{
}
