<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones;

/**
 * Una pestaña de `/demo-soluciones` (sitio de demostración para Japón). Página pública, sin sesión y sin guardar nada: lo que
 * escribe el visitante llega por GET, se valida con `reglas()` y solo sirve para calcular esa respuesta. Todo dato es ficticio.
 * Lo que va por GET queda en la dirección (registro de nginx y última página de la sesión): opciones y números, nunca texto libre.
 *
 * Con la clave `mi-tema` en CatalogoDeSoluciones, la pestaña trae sus propios archivos y no toca ninguno común:
 *  - su clase, en esta carpeta;
 *  - `lang/{ja,en,es}/demo_solucion_mi_tema.php`, con `pestana` y `resumen` (lo demás es suyo), y su tarjeta del índice (TarjetasDelIndice);
 *  - su vista, que extiende `demo-japon.soluciones.marco`.
 */
interface SolucionDeMuestra
{
    /** Vista Blade, p. ej. `demo-japon.soluciones.conciliacion`. */
    public function vista(): string;

    /**
     * Reglas de validación de lo que puede elegir el visitante. Toda entrada con tope; lo que no esté aquí se ignora.
     *
     * @return array<string, list<mixed>>
     */
    public function reglas(): array;

    /**
     * Lo que la vista recibe como `$datos`.
     *
     * @param  array<string, mixed>  $entrada  solo lo que pasó `reglas()`; vacío si no eligió nada o si algo no era válido
     * @return array<string, mixed>
     */
    public function datos(array $entrada, string $idioma): array;
}
