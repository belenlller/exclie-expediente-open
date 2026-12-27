<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\TodosConectados;

use App\Domain\Demo\Soluciones\SolucionDeMuestra;
use Illuminate\Validation\Rule;

/**
 * Pestaña «Todos conectados». Enseña una corrida grabada de la pieza `todos-conectados` (Node.js, en su propio repositorio): aquí no
 * corre ningún proceso ni se calcula nada. Lo que elige el visitante solo escoge un momento de la grabación (`State`).
 */
final class SolucionTodosConectados implements SolucionDeMuestra
{
    public function vista(): string
    {
        return 'demo-japon.soluciones.todos-conectados';
    }

    public function reglas(): array
    {
        return array_map(fn (array $valores): array => ['nullable', 'string', 'max:5', Rule::in($valores)], State::OPTIONS);
    }

    public function datos(array $entrada, string $idioma): array
    {
        $corrida = self::corrida();

        return ['run' => $corrida, 'state' => State::of($corrida, $entrada)];
    }

    /** @return array<string, mixed> */
    public static function corrida(): array
    {
        return json_decode((string) file_get_contents(resource_path('demo-japon/todos-conectados.json')), true, 512, JSON_THROW_ON_ERROR);
    }
}
