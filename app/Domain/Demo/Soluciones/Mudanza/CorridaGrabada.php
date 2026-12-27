<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\Mudanza;

/**
 * La corrida real de la pieza `mudanza` (procesos, DICOM y base verdaderos, datos ficticios), tal como la escribió su guion en
 * `recorded/run.json`. Aquí solo se lee; para cambiarla se vuelve a correr la pieza y se copia el archivo.
 */
final class CorridaGrabada
{
    /** @var array<string, mixed>|null */
    private ?array $datos = null;

    /** @return array<string, mixed> */
    public function todo(): array
    {
        return $this->datos ??= json_decode((string) file_get_contents(resource_path('demo-soluciones/mudanza.json')), true, 32, JSON_THROW_ON_ERROR);
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: int}> tabla, estado, huella y número de transacción de cada renglón, en el orden en que se cargó */
    public function renglones(): array
    {
        return $this->todo()['load']['units'];
    }
}
