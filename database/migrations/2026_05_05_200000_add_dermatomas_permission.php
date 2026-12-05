<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Crea el permiso Spatie 'dermatomas'.
 *
 * Sigue el mismo patrón que 'consultas avanzadas': no se asigna a
 * ningún rol por default. Solo Super Admin lo otorga individualmente
 * a médicos que necesitan el módulo (algólogos, neurólogos, etc.).
 *
 * El permiso controla:
 * - Visibilidad del tab "Dermatoma" dentro de Show.vue de consulta
 * - Acceso a los endpoints REST /v2/(consultations/{c}/)?dermatome-assessments
 */
return new class extends Migration
{
    public function up(): void
    {
        Permission::firstOrCreate(
            ['name' => 'dermatomas', 'guard_name' => 'web']
        );

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'dermatomas')
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
