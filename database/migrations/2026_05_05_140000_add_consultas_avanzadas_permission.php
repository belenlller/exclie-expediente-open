<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Crea el permiso Spatie 'consultas avanzadas'.
 *
 * Diferencia clave con 'editar consulta': este permiso NO se asigna
 * a ningún role. Solo Super Admin lo otorga individualmente desde
 * /v2/settings/consultations-access. Sirve como gate del módulo
 * Consultas en el sidebar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Permission::firstOrCreate(
            ['name' => 'consultas avanzadas', 'guard_name' => 'web']
        );

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'consultas avanzadas')
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
