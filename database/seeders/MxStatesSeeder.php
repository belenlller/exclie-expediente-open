<?php

namespace Database\Seeders;

use App\Models\MxState;
use Illuminate\Database\Seeder;

class MxStatesSeeder extends Seeder
{
    public function run(): void
    {
        $states = [
            ['inegi_code' => '01', 'name' => 'Aguascalientes', 'curp_code' => 'AS'],
            ['inegi_code' => '02', 'name' => 'Baja California', 'curp_code' => 'BC'],
            ['inegi_code' => '03', 'name' => 'Baja California Sur', 'curp_code' => 'BS'],
            ['inegi_code' => '04', 'name' => 'Campeche', 'curp_code' => 'CC'],
            ['inegi_code' => '05', 'name' => 'Coahuila de Zaragoza', 'curp_code' => 'CL'],
            ['inegi_code' => '06', 'name' => 'Colima', 'curp_code' => 'CM'],
            ['inegi_code' => '07', 'name' => 'Chiapas', 'curp_code' => 'CS'],
            ['inegi_code' => '08', 'name' => 'Chihuahua', 'curp_code' => 'CH'],
            ['inegi_code' => '09', 'name' => 'Ciudad de México', 'curp_code' => 'DF'],
            ['inegi_code' => '10', 'name' => 'Durango', 'curp_code' => 'DG'],
            ['inegi_code' => '11', 'name' => 'Guanajuato', 'curp_code' => 'GT'],
            ['inegi_code' => '12', 'name' => 'Guerrero', 'curp_code' => 'GR'],
            ['inegi_code' => '13', 'name' => 'Hidalgo', 'curp_code' => 'HG'],
            ['inegi_code' => '14', 'name' => 'Jalisco', 'curp_code' => 'JC'],
            ['inegi_code' => '15', 'name' => 'México', 'curp_code' => 'MC'],
            ['inegi_code' => '16', 'name' => 'Michoacán de Ocampo', 'curp_code' => 'MN'],
            ['inegi_code' => '17', 'name' => 'Morelos', 'curp_code' => 'MS'],
            ['inegi_code' => '18', 'name' => 'Nayarit', 'curp_code' => 'NT'],
            ['inegi_code' => '19', 'name' => 'Nuevo León', 'curp_code' => 'NL'],
            ['inegi_code' => '20', 'name' => 'Oaxaca', 'curp_code' => 'OC'],
            ['inegi_code' => '21', 'name' => 'Puebla', 'curp_code' => 'PL'],
            ['inegi_code' => '22', 'name' => 'Querétaro', 'curp_code' => 'QT'],
            ['inegi_code' => '23', 'name' => 'Quintana Roo', 'curp_code' => 'QR'],
            ['inegi_code' => '24', 'name' => 'San Luis Potosí', 'curp_code' => 'SP'],
            ['inegi_code' => '25', 'name' => 'Sinaloa', 'curp_code' => 'SL'],
            ['inegi_code' => '26', 'name' => 'Sonora', 'curp_code' => 'SR'],
            ['inegi_code' => '27', 'name' => 'Tabasco', 'curp_code' => 'TC'],
            ['inegi_code' => '28', 'name' => 'Tamaulipas', 'curp_code' => 'TS'],
            ['inegi_code' => '29', 'name' => 'Tlaxcala', 'curp_code' => 'TL'],
            ['inegi_code' => '30', 'name' => 'Veracruz de Ignacio de la Llave', 'curp_code' => 'VZ'],
            ['inegi_code' => '31', 'name' => 'Yucatán', 'curp_code' => 'YN'],
            ['inegi_code' => '32', 'name' => 'Zacatecas', 'curp_code' => 'ZS'],
        ];

        foreach ($states as $state) {
            MxState::updateOrCreate(
                ['inegi_code' => $state['inegi_code']],
                $state
            );
        }
    }
}
