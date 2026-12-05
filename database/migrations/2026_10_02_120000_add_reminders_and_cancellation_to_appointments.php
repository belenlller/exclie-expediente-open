<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recordatorios de cita + cancelación con motivo + cierre automático (2026-10-02).
 *
 * 100 % ADITIVA (PROD con pacientes reales): solo columnas nuevas, todas
 * nullable o con default, sin tocar datos existentes. `cancellation_reason`
 * ya existía en `appointments` desde la tabla original.
 *
 *  - appointments.reminder_sent_at       → correo de recordatorio enviado (idempotencia del comando)
 *  - appointments.whatsapp_reminded_at   → recepción abrió WhatsApp (wa.me) y marcó "recordado"
 *  - appointments.whatsapp_reminded_by   → quién lo marcó
 *  - appointments.canceled_at / canceled_by_user_id → trazabilidad de la cancelación
 *  - appointments.auto_closed_at         → la cerró el comando de cierre automático (no un humano)
 *  - patients.appointment_reminders_opt_out      → el paciente no quiere recordatorios
 *  - organizations.appointment_reminders_enabled → interruptor por organización (default: activo)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            if (! Schema::hasColumn('appointments', 'reminder_sent_at')) {
                $table->timestamp('reminder_sent_at')->nullable()->after('google_event_id');
            }
            if (! Schema::hasColumn('appointments', 'whatsapp_reminded_at')) {
                $table->timestamp('whatsapp_reminded_at')->nullable()->after('reminder_sent_at');
            }
            if (! Schema::hasColumn('appointments', 'whatsapp_reminded_by')) {
                $table->unsignedBigInteger('whatsapp_reminded_by')->nullable()->after('whatsapp_reminded_at');
            }
            if (! Schema::hasColumn('appointments', 'canceled_at')) {
                $table->timestamp('canceled_at')->nullable()->after('cancellation_reason');
            }
            if (! Schema::hasColumn('appointments', 'canceled_by_user_id')) {
                $table->unsignedBigInteger('canceled_by_user_id')->nullable()->after('canceled_at');
            }
            if (! Schema::hasColumn('appointments', 'auto_closed_at')) {
                $table->timestamp('auto_closed_at')->nullable()->after('canceled_by_user_id');
            }
        });

        // Índice para la búsqueda del comando (start + estado + recordatorio).
        Schema::table('appointments', function (Blueprint $table) {
            $table->index(['start', 'status'], 'appointments_start_status_index');
        });

        Schema::table('patients', function (Blueprint $table) {
            if (! Schema::hasColumn('patients', 'appointment_reminders_opt_out')) {
                $table->boolean('appointment_reminders_opt_out')->default(false);
            }
        });

        Schema::table('organizations', function (Blueprint $table) {
            if (! Schema::hasColumn('organizations', 'appointment_reminders_enabled')) {
                $table->boolean('appointment_reminders_enabled')->default(true);
            }
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex('appointments_start_status_index');
            $table->dropColumn([
                'reminder_sent_at', 'whatsapp_reminded_at', 'whatsapp_reminded_by',
                'canceled_at', 'canceled_by_user_id', 'auto_closed_at',
            ]);
        });
        Schema::table('patients', fn (Blueprint $table) => $table->dropColumn('appointment_reminders_opt_out'));
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('appointment_reminders_enabled'));
    }
};
