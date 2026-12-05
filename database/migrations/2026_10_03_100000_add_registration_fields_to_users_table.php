<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registro separado médico/paciente (H-005/H-006, 2026-10-02). Solo aditiva:
 * - account_type: perfil elegido al darse de alta ('doctor' | 'patient').
 * - registered_via: 'password' | 'google'.
 * - privacy_accepted_*: evidencia de aceptación del aviso de privacidad (LFPDPPP).
 * - google_email / google_calendar_enabled / google_granted_scopes: la agenda de
 *   Google se conecta aparte (autorización incremental), solo médicos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'account_type')) {
                $table->string('account_type', 20)->nullable()->index();
            }
            if (! Schema::hasColumn('users', 'registered_via')) {
                $table->string('registered_via', 20)->nullable();
            }
            if (! Schema::hasColumn('users', 'privacy_accepted_at')) {
                $table->timestamp('privacy_accepted_at')->nullable();
            }
            if (! Schema::hasColumn('users', 'privacy_accepted_ip')) {
                $table->string('privacy_accepted_ip', 45)->nullable();
            }
            if (! Schema::hasColumn('users', 'google_email')) {
                $table->string('google_email')->nullable();
            }
            if (! Schema::hasColumn('users', 'google_calendar_enabled')) {
                $table->boolean('google_calendar_enabled')->default(false);
            }
            if (! Schema::hasColumn('users', 'google_granted_scopes')) {
                $table->text('google_granted_scopes')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (['account_type', 'registered_via', 'privacy_accepted_at', 'privacy_accepted_ip', 'google_email', 'google_calendar_enabled', 'google_granted_scopes'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    if ($col === 'account_type') {
                        $table->dropIndex(['account_type']);
                    }
                    $table->dropColumn($col);
                }
            }
        });
    }
};
