<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P1-2 (2026-11-02): el resumen de 24 h del portal no se podía revocar ni dejaba registro de quién lo abrió.
 * Cada enlace generado queda aquí (solo el hash del token), con vencimiento, revocación y contador de vistas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_summary_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedInteger('view_count')->default(0);
            $table->timestamp('last_viewed_at')->nullable();
            $table->string('last_viewed_ip', 45)->nullable();
            $table->timestamps();
            $table->index(['patient_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_summary_links');
    }
};
