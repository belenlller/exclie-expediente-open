<?php

namespace Tests\Unit\Dashboard;

use App\Domain\Clinical\Services\DashboardGreeting;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Nombre del saludo del tablero: el título solo con certeza (escrito en el nombre, o el del perfil si no es el «Dr.»
 * por omisión), nunca a quien no es médico, y sin perder abreviaturas que no son título. Nombres ficticios.
 */
class DashboardGreetingTest extends TestCase
{
    /** @return array<string, array{0: ?string, 1: ?string, 2: bool, 3: string}> */
    public static function casos(): array
    {
        return [
            'título en el nombre gana al del perfil por omisión' => ['Dra. Ana López', 'Dr.', true, 'Dra. Ana'],
            'título en el nombre gana al del perfil' => ['Dra. Ana López', 'Lic.', true, 'Dra. Ana'],
            'título pegado al nombre' => ['Dra.Ana López', 'Dr.', true, 'Dra. Ana'],
            'título sin punto' => ['dra ana lópez', null, true, 'Dra. ana'],
            'título del perfil distinto del de omisión' => ['Ana López', 'Dra.', true, 'Dra. Ana'],
            'título del perfil por omisión: sin título' => ['Ana López', 'Dr.', true, 'Ana'],
            'sin título en ningún lado' => ['Luis Pérez', null, true, 'Luis'],
            'abreviatura que no es título' => ['Ma. Fernanda Ruiz', 'Dr.', true, 'Ma. Fernanda'],
            'título y abreviatura' => ['Dra. Ma. Fernanda Ruiz', 'Dr.', true, 'Dra. Ma. Fernanda'],
            'un nombre que empieza como título no lo es' => ['Drake Soto', 'Dr.', true, 'Drake'],
            'solo el título: sin nombre' => ['Dra.', 'Dr.', true, ''],
            'nombre vacío' => [null, 'Dra.', true, ''],
            'quien no es médico no recibe título del perfil' => ['Rosa Díaz', 'Dra.', false, 'Rosa'],
            'quien no es médico no recibe título del nombre' => ['Dr. Rosa Díaz', 'Dr.', false, 'Rosa'],
            'espacios de más' => ['  Dr.   Luis   Pérez ', 'Dr.', true, 'Dr. Luis'],
        ];
    }

    #[DataProvider('casos')]
    public function test_nombre_del_saludo(?string $nombre, ?string $tituloPerfil, bool $esMedico, string $esperado): void
    {
        $this->assertSame($esperado, (new DashboardGreeting)->name($nombre, $tituloPerfil, $esMedico));
    }
}
