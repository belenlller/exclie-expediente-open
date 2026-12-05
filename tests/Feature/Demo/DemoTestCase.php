<?php

namespace Tests\Feature\Demo;

use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

abstract class DemoTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'demo.enabled' => true,
            'scout.driver' => null,
            // Volúmenes chicos: el contrato es el mismo, el test corre en segundos
            'demo.volumes' => [
                'historic_patients' => 5,
                'new_patients_today' => 1,
                'appointments_today' => 3,
            ],
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['Médico', 'Administrador', 'Super Admin', 'Paciente', 'Asistente', 'Enfermería'] as $roleName) {
            Role::query()->firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);
        }
    }
}
