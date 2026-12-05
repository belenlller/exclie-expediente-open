<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $this->command->info('🔄 Creando permisos atómicos...');

        // ============================================
        // PERMISOS - PACIENTES
        // ============================================
        $patientPermissions = [
            'ver pacientes',
            'crear pacientes',
            'editar pacientes',
            'eliminar pacientes',
            'ver historia clinica',
            'exportar pacientes',
        ];

        foreach ($patientPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // ============================================
        // PERMISOS - CONSULTAS
        // ============================================
        $consultationPermissions = [
            'ver consultas',
            'crear consulta',
            'editar consulta',
            'eliminar consulta',
            'cerrar consulta',
            'imprimir receta',
            'imprimir informe',
        ];

        foreach ($consultationPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // ============================================
        // PERMISOS - CITAS/AGENDA
        // ============================================
        $appointmentPermissions = [
            'ver agenda',
            'agendar cita',
            'editar cita',
            'cancelar cita',
            'ver calendario completo',
        ];

        foreach ($appointmentPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // ============================================
        // PERMISOS - ADMINISTRACIÓN
        // ============================================
        $adminPermissions = [
            'configurar sistema',
            'gestionar usuarios',
            'ver logs',
            'gestionar plantillas',
            'gestionar catalogos medicos',
            'ver reportes financieros',
            'gestionar aseguradoras',
        ];

        foreach ($adminPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // ============================================
        // PERMISOS - DOCUMENTOS Y ARCHIVOS
        // ============================================
        $documentPermissions = [
            'subir archivos',
            'ver archivos',
            'eliminar archivos',
            'subir fotos clinicas',
            'ver fotos clinicas',
            'subir estudios',
            'ver estudios',
        ];

        foreach ($documentPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // ============================================
        // PERMISOS - ELIMINACIÓN (Solo Super Admin)
        // ============================================
        $deletionPermissions = [
            'eliminar pacientes',
            'eliminar medicos',
            'eliminar usuarios',
        ];

        foreach ($deletionPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // ============================================
        // PERMISOS - GESTIÓN DE USUARIOS SUBORDINADOS
        // ============================================
        $userManagementPermissions = [
            'crear usuarios subordinados',
            'editar usuarios subordinados',
            'ver usuarios subordinados',
        ];

        foreach ($userManagementPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // ============================================
        // PERMISOS - APROBACIÓN DE CONSULTAS (Enfermería)
        // ============================================
        $approvalPermissions = [
            'aprobar consulta enfermeria',
            'ver consultas pendientes',
        ];

        foreach ($approvalPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // ============================================
        // PERMISOS - RECIBOS Y FACTURACIÓN
        // ============================================
        $receiptPermissions = [
            'gestionar recibos',
            'crear recibo',
            'editar recibo',
            'ver recibos',
            'imprimir recibo',
        ];

        foreach ($receiptPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // ============================================
        // PERMISOS - ANTECEDENTES
        // ============================================
        $antecedentPermissions = [
            'gestionar antecedentes',
            'crear antecedente',
            'editar antecedente',
            'ver antecedentes',
        ];

        foreach ($antecedentPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // ============================================
        // PERMISOS - INVITACIONES
        // ============================================
        $invitationPermissions = [
            'invitar medicos',
            'ver invitaciones',
            'cancelar invitacion',
        ];

        foreach ($invitationPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // ============================================
        // PERMISOS - MENSAJERÍA
        // ============================================
        $messagePermissions = [
            'enviar mensajes',
            'ver mensajes',
            'contactar super admin',
        ];

        foreach ($messagePermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->command->info('✅ Permisos creados: '.Permission::count());

        // ============================================
        // ROLES Y ASIGNACIÓN DE PERMISOS
        // ============================================

        $this->command->info('🔄 Creando roles...');

        // ============================================
        // ROL: SUPER ADMIN
        // ============================================
        $superAdmin = Role::firstOrCreate([
            'name' => 'Super Admin',
            'guard_name' => 'web',
        ]);
        $superAdmin->givePermissionTo(Permission::all());
        $this->command->info('  ✅ Super Admin - Todos los permisos');

        // ============================================
        // ROL: MÉDICO
        // ============================================
        $medico = Role::firstOrCreate([
            'name' => 'Médico',
            'guard_name' => 'web',
        ]);
        $medico->givePermissionTo([
            // Pacientes (solo los suyos - se controla con policies)
            'ver pacientes',
            'crear pacientes',
            'editar pacientes',
            'ver historia clinica',
            // Consultas
            'ver consultas',
            'crear consulta',
            'editar consulta',
            'cerrar consulta',
            'imprimir receta',
            'imprimir informe',
            'aprobar consulta enfermeria',
            'ver consultas pendientes',
            // Agenda (solo sus citas)
            'ver agenda',
            'agendar cita',
            'editar cita',
            'cancelar cita',
            // Documentos
            'subir archivos',
            'ver archivos',
            'subir fotos clinicas',
            'ver fotos clinicas',
            'subir estudios',
            'ver estudios',
            // Recibos (solo los suyos)
            'ver recibos',
            'crear recibo',
            'imprimir recibo',
            // Gestión de subordinados
            'crear usuarios subordinados',
            'editar usuarios subordinados',
            'ver usuarios subordinados',
            // Invitaciones
            'invitar medicos',
            'ver invitaciones',
            'cancelar invitacion',
            // Antecedentes
            'gestionar antecedentes',
            'crear antecedente',
            'editar antecedente',
            'ver antecedentes',
            // Mensajería
            'enviar mensajes',
            'ver mensajes',
            'contactar super admin',
        ]);
        $this->command->info('  ✅ Médico - Permisos clínicos + gestión de subordinados + invitaciones');

        // ============================================
        // ROL: ASISTENTE / RECEPCIÓN
        // ============================================
        $asistente = Role::firstOrCreate([
            'name' => 'Asistente',
            'guard_name' => 'web',
        ]);
        $asistente->givePermissionTo([
            // Pacientes (NO ver historia clínica completa)
            'ver pacientes',
            'crear pacientes',
            'editar pacientes',
            // Agenda completa
            'ver agenda',
            'agendar cita',
            'editar cita',
            'cancelar cita',
            'ver calendario completo',
            // Documentos
            'ver archivos',
            'subir archivos',
            // Recibos
            'ver recibos',
            'crear recibo',
            'editar recibo',
            'imprimir recibo',
            // Estudios
            'subir estudios',
            'ver estudios',
            // Antecedentes
            'gestionar antecedentes',
            'crear antecedente',
            'editar antecedente',
            'ver antecedentes',
            // Mensajería
            'enviar mensajes',
            'ver mensajes',
        ]);
        $this->command->info('  ✅ Recepción - Agenda, pacientes, recibos, estudios y antecedentes');

        // ============================================
        // ROL: ENFERMERÍA
        // ============================================
        $enfermeria = Role::firstOrCreate([
            'name' => 'Enfermería',
            'guard_name' => 'web',
        ]);
        $enfermeria->givePermissionTo([
            // Pacientes (puede ver y editar)
            'ver pacientes',
            'editar pacientes',
            // Consultas (crea consultas pendientes de aprobación)
            'ver consultas',
            'crear consulta',
            'editar consulta',
            'cerrar consulta',
            'imprimir receta',
            // Agenda
            'ver agenda',
            'agendar cita',
            'editar cita',
            'cancelar cita',
            // Documentos
            'ver archivos',
            'subir archivos',
            'subir fotos clinicas',
            'ver fotos clinicas',
            'subir estudios',
            'ver estudios',
            // Recibos
            'ver recibos',
            'crear recibo',
            'imprimir recibo',
            // Antecedentes
            'gestionar antecedentes',
            'crear antecedente',
            'editar antecedente',
            'ver antecedentes',
            // Mensajería
            'enviar mensajes',
            'ver mensajes',
            // NO tiene: gestionar usuarios, invitar médicos, eliminar, ni ver usuarios subordinados
        ]);
        $this->command->info('  ✅ Enfermería - Todo excepto gestión de usuarios (consultas requieren aprobación)');

        // ============================================
        // ROL: PACIENTE (Portal)
        // ============================================
        $paciente = Role::firstOrCreate([
            'name' => 'Paciente',
            'guard_name' => 'web',
        ]);
        // Los pacientes solo pueden ver sus propios datos (esto se controla con policies)
        $paciente->givePermissionTo([
            'ver pacientes', // Limitado a sí mismo vía policy
            'ver consultas', // Limitado a sus consultas vía policy
            'ver archivos',  // Limitado a sus archivos vía policy
        ]);
        $this->command->info('  ✅ Paciente - Solo sus propios datos (vía policies)');

        // ============================================
        // ROL: ADMINISTRADOR (No médico)
        // ============================================
        $admin = Role::firstOrCreate([
            'name' => 'Administrador',
            'guard_name' => 'web',
        ]);
        $admin->givePermissionTo([
            // Administración (sin eliminar usuarios)
            'configurar sistema',
            'gestionar usuarios',
            'ver logs',
            'gestionar plantillas',
            'gestionar catalogos medicos',
            'ver reportes financieros',
            'gestionar aseguradoras',
            // Pacientes (acceso total sin eliminar)
            'ver pacientes',
            'crear pacientes',
            'editar pacientes',
            'ver historia clinica',
            'exportar pacientes',
            // Consultas (acceso total sin eliminar)
            'ver consultas',
            'crear consulta',
            'editar consulta',
            'cerrar consulta',
            'imprimir receta',
            'imprimir informe',
            // Agenda completa
            'ver agenda',
            'agendar cita',
            'editar cita',
            'cancelar cita',
            'ver calendario completo',
            // Documentos (sin eliminar)
            'ver archivos',
            'subir archivos',
            'subir fotos clinicas',
            'ver fotos clinicas',
            'subir estudios',
            'ver estudios',
            // Recibos
            'gestionar recibos',
            'crear recibo',
            'editar recibo',
            'ver recibos',
            'imprimir recibo',
            // Antecedentes
            'gestionar antecedentes',
            'crear antecedente',
            'editar antecedente',
            'ver antecedentes',
            // Invitaciones
            'invitar medicos',
            'ver invitaciones',
            // Mensajería
            'enviar mensajes',
            'ver mensajes',
            // NO tiene: eliminar pacientes, eliminar medicos, eliminar usuarios, eliminar archivos, eliminar consultas
        ]);
        $this->command->info('  ✅ Administrador - Acceso total sin permisos de eliminación');

        $this->command->newLine();
        $this->command->info('📊 RESUMEN:');
        $this->command->table(
            ['Rol', 'Permisos Asignados'],
            [
                ['Super Admin', 'Todos ('.Permission::count().')'],
                ['Médico', $medico->permissions->count()],
                ['Asistente', $asistente->permissions->count()],
                ['Enfermería', $enfermeria->permissions->count()],
                ['Paciente', $paciente->permissions->count()],
                ['Administrador', $admin->permissions->count()],
            ]
        );

        $this->command->newLine();
        // ============================================
        // ASIGNACIÓN DE ROLES INICIALES
        // ============================================
        $user = \App\Models\User::find(1);
        if ($user) {
            $user->assignRole('Super Admin');
            $this->command->info("  ✅ Usuario ID 1 ({$user->email}) asignado como Super Admin");
        } else {
            $this->command->warn('  ⚠️ Usuario ID 1 no encontrado. Asegúrate de correr el AdminUserSeeder.');
        }
    }
}
